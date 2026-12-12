<?php

require_once __DIR__ . '/XlsxWorkbook.php';

/** Reads the one-sheet assessment files used by the AIML course workflow. */
final class AssessmentComponentWorkbook
{
    private static function value(array $rows, $row, $column)
    {
        return isset($rows[$row][$column]) ? trim((string)$rows[$row][$column]) : '';
    }

    private static function outcomeCodes($raw)
    {
        $raw = strtoupper(trim((string)$raw));
        if ($raw === '') return array();
        preg_match_all('/CO\s*(\d+)/i', $raw, $matches);
        $numbers = array();
        foreach ($matches[1] as $number) $numbers[] = (int)$number;
        if (!$numbers) {
            $clean = preg_replace('/\bCO\b/i', '', $raw);
            foreach (preg_split('/[,;\/]+/', $clean) as $number) {
                $number = trim($number);
                if ($number !== '' && ctype_digit($number)) $numbers[] = (int)$number;
            }
        } elseif (preg_match('/CO\s*\d+\s*[,;]\s*(\d+(?:\s*[,;]\s*\d+)*)/i', $raw, $tail)) {
            foreach (preg_split('/\s*[,;]\s*/', $tail[1]) as $number) $numbers[] = (int)$number;
        }
        $codes = array();
        foreach ($numbers as $number) {
            if ($number < 1 || $number > 40) throw new RuntimeException('CO numbers in the workbook must be between 1 and 40.');
            $codes['CO' . $number] = true;
        }
        return array_keys($codes);
    }

    private static function parseCourseCode(array $sheets)
    {
        foreach ($sheets as $rows) {
            for ($row = 1; $row <= 8; $row++) {
                foreach (isset($rows[$row]) ? $rows[$row] : array() as $value) {
                    if (preg_match('/\b(\d{2}[A-Z]{2,}\d{2,})\b/i', (string)$value, $match)) return strtoupper($match[1]);
                }
            }
        }
        return '';
    }

    private static function parseCourseTitle(array $sheets)
    {
        foreach ($sheets as $rows) {
            for ($row = 1; $row <= 8; $row++) {
                foreach (isset($rows[$row]) ? $rows[$row] : array() as $value) {
                    if (preg_match('/Course Name\s*:\s*(.+?)(?:\s+Department\s*:|$)/i', (string)$value, $match)) return trim($match[1]);
                }
            }
        }
        return '';
    }

    public static function parseAssessment($path, $component, $type)
    {
        $type = strtoupper((string)$type);
        if (!in_array($type, array('FORMATIVE', 'SUMMATIVE'), true)) throw new InvalidArgumentException('Choose a valid assessment type.');
        $sheets = AssessmentXlsxWorkbook::read($path, false);
        if (!isset($sheets['OBE_ANALYSIS'])) throw new RuntimeException('This assessment file needs an OBE_ANALYSIS worksheet.');
        $rows = $sheets['OBE_ANALYSIS'];
        $courseCode = self::parseCourseCode($sheets);
        if ($courseCode === '') throw new RuntimeException('The course code could not be read from the workbook heading.');
        $lastColumn = max(array_merge(array(1), array_keys(isset($rows[10]) ? $rows[10] : array())));
        if ($lastColumn < 2) throw new RuntimeException('The workbook has no assessment question columns.');

        $data = array(
            'students' => array(), 'items' => array(), 'marks' => array(), 'mappings' => array(),
            'ratings' => array(), 'survey_aggregates' => array(), 'co_codes' => array(),
            'program_codes' => array(), 'source_format' => 'SJEC component workbook',
            'source_course_code' => $courseCode, 'source_course_title' => self::parseCourseTitle($sheets), 'source_components' => array((string)$component)
        );
        $itemColumns = array();
        $itemLabels = array();
        foreach (range(2, $lastColumn) as $column) {
            $label = self::value($rows, 7, $column);
            $coText = self::value($rows, 9, $column);
            $maxText = self::value($rows, 10, $column);
            if ($label === '' && $coText === '' && $maxText === '') continue;
            if ($label === '' || !is_numeric($maxText) || (float)$maxText <= 0) throw new RuntimeException('Question ' . $column . ' needs a question label and a positive maximum mark.');
            $cos = self::outcomeCodes($coText);
            if (!$cos) throw new RuntimeException('Question ' . $label . ' has no valid CO mapping.');
            if ((float)$maxText > 1000) throw new RuntimeException('Question ' . $label . ' has an unusually large maximum mark.');
            foreach ($cos as $co) {
                $itemCode = strtoupper((string)$component) . '-' . preg_replace('/[^A-Z0-9_-]/i', '-', $label) . '-' . $co;
                if (strlen($itemCode) > 80) $itemCode = substr($itemCode, 0, 60) . '-' . substr(hash('sha256', $itemCode), 0, 12);
                $data['items'][$itemCode] = array(
                    'code' => $itemCode, 'type' => $type, 'category' => substr((string)$component, 0, 80),
                    'co' => $co, 'max' => (float)$maxText
                );
                $itemColumns[$column][] = $itemCode;
                $itemLabels[$column] = $label;
                $data['co_codes'][$co] = $co;
            }
        }
        if (!$itemColumns) throw new RuntimeException('No assessment questions with CO mappings were found.');

        $seen = array(); $invalidMarks = array();
        foreach ($rows as $rowNumber => $row) {
            if ((int)$rowNumber < 11) continue;
            $usn = strtoupper(trim((string)(isset($row[1]) ? $row[1] : '')));
            if ($usn === '' || !preg_match('/^(?=.*[A-Z])(?=.*\d)[A-Z0-9-]{5,80}$/', $usn)) continue;
            if (isset($seen[$usn])) throw new RuntimeException('The workbook repeats student USN ' . $usn . '. Remove duplicate student rows and retry.');
            $seen[$usn] = true;
            $name = '';
            if (isset($row[2]) && !is_numeric($row[2]) && !in_array(trim((string)$row[2]), array('', '-'), true)) $name = trim((string)$row[2]);
            $data['students'][$usn] = $name;
            foreach ($itemColumns as $column => $itemCodes) {
                $rawMark = isset($row[$column]) ? trim((string)$row[$column]) : '';
                if ($rawMark === '' || $rawMark === '-') continue; // Blank or dash means unattempted.
                if (!is_numeric($rawMark)) throw new RuntimeException('A mark in ' . $component . ' is not numeric. Correct the workbook and retry.');
                $mark = (float)$rawMark;
                foreach ($itemCodes as $itemCode) {
                    if ($mark < 0 || $mark > $data['items'][$itemCode]['max']) {
                        $invalidMarks[] = 'row ' . (int)$rowNumber . ', question ' . $itemLabels[$column] . ': mark ' . $mark . ' exceeds maximum ' . $data['items'][$itemCode]['max'];
                        continue;
                    }
                    $data['marks'][] = array('usn' => $usn, 'item_code' => $itemCode, 'marks' => $mark);
                }
            }
        }
        if ($invalidMarks) throw new RuntimeException('Correct marks outside question maxima before upload: ' . implode('; ', array_slice($invalidMarks, 0, 10)) . (count($invalidMarks) > 10 ? '; and more.' : '.'));
        if (!$data['students']) throw new RuntimeException('No student rows with valid USNs were found.');
        if (!$data['marks']) throw new RuntimeException('No attempted student marks were found. Blank and dash cells are treated as unattempted; numeric zero is an attempted mark.');
        $data['co_codes'] = array_values($data['co_codes']);
        return $data;
    }

    public static function parseSurvey($path)
    {
        $sheets = AssessmentXlsxWorkbook::read($path, false);
        $rows = isset($sheets['Sheet1']) ? $sheets['Sheet1'] : (isset($sheets['Survey']) ? $sheets['Survey'] : null);
        if ($rows === null) throw new RuntimeException('The survey workbook needs a Sheet1 or Survey worksheet.');
        $data = array('students' => array(), 'ratings' => array(), 'survey_aggregates' => array(), 'source_course_code' => self::parseCourseCode($sheets), 'source_components' => array('SURVEY'));
        $surveyRows = isset($sheets['Survey']) ? $sheets['Survey'] : array();
        $surveyHeaders = array();
        foreach (isset($surveyRows[1]) ? $surveyRows[1] : array() as $column => $value) $surveyHeaders[strtolower(preg_replace('/[^a-z]/i', '', (string)$value))] = $column;
        if (isset($surveyHeaders['usn'], $surveyHeaders['co'], $surveyHeaders['rating'])) {
                foreach ($surveyRows as $rowNumber => $row) {
                    if ($rowNumber === 1) continue;
                    $usn = strtoupper(trim((string)(isset($row[$surveyHeaders['usn']]) ? $row[$surveyHeaders['usn']] : '')));
                    $rawCo = trim((string)(isset($row[$surveyHeaders['co']]) ? $row[$surveyHeaders['co']] : ''));
                    $rating = isset($row[$surveyHeaders['rating']]) ? $row[$surveyHeaders['rating']] : '';
                    if ($usn === '' && $rawCo === '' && $rating === '') continue;
                    $co = self::normalizeSurveyCo($rawCo);
                    if (!preg_match('/^(?=.*[A-Z])(?=.*\d)[A-Z0-9-]{5,80}$/', $usn)) throw new RuntimeException('The survey contains an invalid student USN.');
                    if (!is_numeric($rating) || (int)$rating < 1 || (int)$rating > 5 || (float)$rating !== (float)(int)$rating) throw new RuntimeException('Survey ratings must be whole numbers from 1 to 5.');
                    $data['ratings'][] = array('usn' => $usn, 'co' => $co, 'rating' => (int)$rating);
                }
                if (!$data['ratings']) throw new RuntimeException('No student survey ratings were found.');
                return $data;
        }
        $firstCo = self::value($rows, 1, 2);
        if (stripos($firstCo, 'CO') === false && !preg_match('/\d+\.\d+/', $firstCo)) throw new RuntimeException('The survey header row needs a CO code for each question.');
        for ($column = 2; $column <= 40; $column++) {
            $rawCo = self::value($rows, 1, $column);
            if ($rawCo === '') continue;
            $co = self::normalizeSurveyCo($rawCo);
            $hasCounts = false;
            for ($row = 7; $row <= 11; $row++) {
                $rating = self::value($rows, $row, 1);
                $count = self::value($rows, $row, $column);
                if ($rating === '' && $count === '') continue;
                if (!is_numeric($rating) || (int)$rating < 1 || (int)$rating > 5 || (float)$rating !== (float)(int)$rating || !is_numeric($count) || (int)$count < 0 || (float)$count !== (float)(int)$count) throw new RuntimeException('Survey counts must use ratings 1–5 and non-negative whole response counts.');
                if ((int)$count > 0) {
                    $data['survey_aggregates'][] = array('co' => $co, 'rating' => (int)$rating, 'count' => (int)$count);
                    $hasCounts = true;
                }
            }
            if (!$hasCounts) throw new RuntimeException('No course-end survey counts were found for ' . $rawCo . '.');
        }
        if (!$data['survey_aggregates']) throw new RuntimeException('No course-end survey response counts were found.');
        return $data;
    }

    private static function normalizeSurveyCo($raw)
    {
        if (preg_match('/CO\s*(\d+)/i', $raw, $match)) return 'CO' . (int)$match[1];
        if (preg_match('/\.(\d+)\s*$/', $raw, $match)) return 'CO' . (int)$match[1];
        throw new RuntimeException('Unrecognized course outcome in the survey header: ' . $raw . '.');
    }

    public static function parseMappings($path)
    {
        $sheets = AssessmentXlsxWorkbook::read($path, false);
        $mappingRows = isset($sheets['Mappings']) ? $sheets['Mappings'] : null;
        $mappings = array(); $programCodes = array(); $coCodes = array();
        if ($mappingRows !== null) {
            $header = isset($mappingRows[1]) ? $mappingRows[1] : array();
            $columns = array();
            foreach ($header as $column => $value) $columns[strtolower(preg_replace('/[^a-z]/i', '', (string)$value))] = $column;
            foreach (array('co', 'outcome', 'weight') as $required) if (!isset($columns[$required])) throw new RuntimeException('Mappings sheet needs CO, Outcome, and Weight columns.');
            foreach ($mappingRows as $rowNumber => $row) {
                if ($rowNumber === 1) continue;
                $rawCo = trim((string)(isset($row[$columns['co']]) ? $row[$columns['co']] : ''));
                $target = strtoupper(trim((string)(isset($row[$columns['outcome']]) ? $row[$columns['outcome']] : '')));
                $weight = isset($row[$columns['weight']]) ? $row[$columns['weight']] : '';
                if ($rawCo === '' && $target === '' && $weight === '') continue;
                $co = self::normalizeSurveyCo($rawCo);
                self::addMapping($mappings, $programCodes, $coCodes, $co, $target, $weight);
            }
        } else {
            $rows = reset($sheets);
            if (!$rows) throw new RuntimeException('The mapping workbook is empty.');
            $headerRow = 14;
            $coColumn = 1;
            $targetColumns = array();
            foreach (isset($rows[$headerRow]) ? $rows[$headerRow] : array() as $column => $value) {
                $target = strtoupper(trim((string)$value));
                if (preg_match('/^(PO|PSO)\s*\d+$/', $target)) $targetColumns[$column] = preg_replace('/\s+/', '', $target);
            }
            if (!$targetColumns) throw new RuntimeException('The mapping workbook needs a matrix header row containing PO and PSO codes.');
            foreach ($rows as $rowNumber => $row) {
                if ($rowNumber <= $headerRow) continue;
                $rawCo = trim((string)(isset($row[$coColumn]) ? $row[$coColumn] : ''));
                if ($rawCo === '') continue;
                $co = self::normalizeSurveyCo($rawCo);
                foreach ($targetColumns as $column => $target) {
                    $weight = isset($row[$column]) ? $row[$column] : '';
                    if ($weight === '' || $weight === '0') continue;
                    self::addMapping($mappings, $programCodes, $coCodes, $co, $target, $weight);
                }
            }
        }
        if (!$mappings) throw new RuntimeException('No CO-to-PO/PSO mapping weights were found.');
        return array('mappings' => array_values($mappings), 'program_codes' => $programCodes, 'co_codes' => array_keys($coCodes), 'source_course_code' => self::parseCourseCode($sheets));
    }

    private static function addMapping(array &$mappings, array &$programCodes, array &$coCodes, $co, $target, $weight)
    {
        if (!preg_match('/^(PO|PSO)\d+$/', $target)) throw new RuntimeException('Mapping outcome codes must look like PO1 or PSO1.');
        if (!is_numeric($weight) || (float)$weight < 1 || (float)$weight > 3 || (float)$weight !== (float)(int)$weight) throw new RuntimeException('CO-to-PO/PSO weights must be whole values from 1 to 3.');
        $key = $co . '|' . $target;
        if (isset($mappings[$key])) throw new RuntimeException('The mapping workbook repeats ' . $co . ' to ' . $target . '.');
        $mappings[$key] = array('co' => $co, 'target' => $target, 'weight' => (float)$weight);
        $programCodes[$target] = substr($target, 0, 3) === 'PSO' ? 'PSO' : 'PO';
        $coCodes[$co] = true;
    }

    public static function combine(array $parts)
    {
        $data = array('students' => array(), 'items' => array(), 'marks' => array(), 'mappings' => array(), 'ratings' => array(), 'survey_aggregates' => array(), 'co_codes' => array(), 'required_co_codes' => array(), 'program_codes' => array(), 'source_format' => 'SJEC component bundle', 'source_course_code' => '', 'source_course_title' => '', 'source_components' => array());
        $markKeys = array(); $ratingKeys = array(); $mappingKeys = array();
        foreach ($parts as $component => $part) {
            if (!empty($part['source_course_code'])) {
                $code = strtoupper((string)$part['source_course_code']);
                if ($data['source_course_code'] !== '' && $data['source_course_code'] !== $code) throw new RuntimeException('The uploaded files belong to different course codes (' . $data['source_course_code'] . ' and ' . $code . '). Use files for one course offering.');
                $data['source_course_code'] = $code;
            }
            if (!empty($part['source_course_title']) && $data['source_course_title'] === '') $data['source_course_title'] = (string)$part['source_course_title'];
            $data['source_components'][] = (string)$component;
            foreach (isset($part['students']) ? $part['students'] : array() as $usn => $name) {
                if (isset($data['students'][$usn]) && $data['students'][$usn] !== '' && $name !== '' && $data['students'][$usn] !== $name) throw new RuntimeException('Student ' . $usn . ' has different names across the uploaded files.');
                if (!isset($data['students'][$usn]) || $data['students'][$usn] === '') $data['students'][$usn] = $name;
            }
            foreach (isset($part['items']) ? $part['items'] : array() as $itemCode => $item) {
                if (isset($data['items'][$itemCode])) throw new RuntimeException('Duplicate assessment item code ' . $itemCode . ' across uploads.');
                $data['items'][$itemCode] = $item;
                $data['co_codes'][$item['co']] = $item['co'];
                $data['required_co_codes'][$item['co']] = $item['co'];
            }
            foreach (isset($part['marks']) ? $part['marks'] : array() as $mark) {
                $key = $mark['usn'] . '|' . $mark['item_code'];
                if (isset($markKeys[$key])) throw new RuntimeException('A student/item mark is duplicated across the uploaded files.');
                $markKeys[$key] = true; $data['marks'][] = $mark;
            }
            foreach (isset($part['mappings']) ? $part['mappings'] : array() as $mapping) {
                $key = $mapping['co'] . '|' . $mapping['target'];
                if (!isset($mappingKeys[$key])) { $mappingKeys[$key] = true; $data['mappings'][] = $mapping; }
            }
            foreach (isset($part['program_codes']) ? $part['program_codes'] : array() as $code => $kind) $data['program_codes'][$code] = $kind;
            foreach (isset($part['co_codes']) ? $part['co_codes'] : array() as $co) {
                $data['co_codes'][$co] = $co;
            }
            foreach (isset($part['ratings']) ? $part['ratings'] : array() as $rating) {
                $key = $rating['usn'] . '|' . $rating['co'];
                if (isset($ratingKeys[$key])) throw new RuntimeException('A student has duplicate survey ratings for the same CO.');
                $ratingKeys[$key] = true; $data['ratings'][] = $rating;
                if (!isset($data['students'][$rating['usn']])) $data['students'][$rating['usn']] = '';
            }
            foreach (isset($part['survey_aggregates']) ? $part['survey_aggregates'] : array() as $aggregate) $data['survey_aggregates'][] = $aggregate;
        }
        foreach ($data['mappings'] as $mapping) {
            if (!isset($data['co_codes'][$mapping['co']])) throw new RuntimeException('The mapping workbook includes ' . $mapping['co'] . ', but no uploaded assessment question maps to that CO.');
        }
        $data['co_codes'] = array_values($data['co_codes']);
        $data['required_co_codes'] = array_values($data['required_co_codes']);
        if (count($data['marks']) > 200000) throw new RuntimeException('The assessment bundle has more than 200,000 mark entries.');
        return $data;
    }
}
