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
        if (isset($sheets['CIE_QP_REPORT'])) return self::parseCieSee($sheets, $component, $type);
        if (!isset($sheets['OBE_ANALYSIS'])) throw new RuntimeException('This assessment file needs an OBE_ANALYSIS worksheet.');
        $rows = $sheets['OBE_ANALYSIS'];
        if (self::value($rows, 5, 1) === 'Student Name' && self::value($rows, 6, 1) === 'Max Marks') {
            return self::parseSjecMarks($sheets, $component, $type);
        }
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

    /** Normalizes labels such as 6-a, 6 A, or 6_a to the same question key. */
    public static function normalizeQuestionLabel($label)
    {
        $label = strtolower(trim((string)$label));
        if (preg_match('/\bpbl\b/i', $label)) return 'pbl';
        return preg_replace('/[^a-z0-9]/', '', $label);
    }

    private static function parseSjecMarks(array $sheets, $component, $type)
    {
        $rows = $sheets['OBE_ANALYSIS'];
        $courseCode = self::parseCourseCode($sheets);
        if ($courseCode === '') throw new RuntimeException('The course code could not be read from the workbook heading.');
        $slotByCode = array('IA1' => 'ia1', 'IA2' => 'ia2', 'AGMT' => 'assignment', 'OAA' => 'oaa');
        $slot = isset($slotByCode[strtoupper($component)]) ? $slotByCode[strtoupper($component)] : strtolower((string)$component);
        $maxColumn = 0;
        foreach (isset($rows[6]) ? $rows[6] : array() as $col => $value) $maxColumn = max($maxColumn, (int)$col);
        if ($maxColumn < 4) throw new RuntimeException('The workbook has no question columns with maximum marks.');
        $data = array('students' => array(), 'items' => array(), 'pending_items' => array(), 'marks' => array(), 'mappings' => array(), 'ratings' => array(), 'survey_aggregates' => array(), 'co_codes' => array(), 'program_codes' => array(), 'source_format' => 'SJEC OBE_ANALYSIS assessment sheet', 'source_course_code' => $courseCode, 'source_course_title' => self::parseCourseTitle($sheets), 'source_components' => array((string)$component));
        $columns = array();
        for ($col = 4; $col <= $maxColumn; $col++) {
            $label = self::value($rows, 5, $col); $max = self::value($rows, 6, $col);
            if ($label === '' && $max === '') continue;
            if ($label === '' || !is_numeric($max) || (float)$max <= 0 || (float)$max > 1000) throw new RuntimeException('Question column ' . AssessmentXlsxWorkbook::columnName($col) . ' needs a question label and a positive maximum mark.');
            $rawCode = strtoupper((string)$component) . '-' . AssessmentXlsxWorkbook::columnName($col) . '-' . preg_replace('/[^A-Z0-9_-]/i', '-', $label);
            if (strlen($rawCode) > 80) $rawCode = substr($rawCode, 0, 60) . '-' . substr(hash('sha256', $rawCode), 0, 12);
            $data['pending_items'][$rawCode] = array('code' => $rawCode, 'type' => $type, 'category' => substr($label, 0, 80), 'co' => null, 'max' => (float)$max, 'component_slot' => $slot, 'question_key' => self::normalizeQuestionLabel($label), 'question_label' => $label);
            $columns[$col] = $rawCode;
        }
        if (!$columns) throw new RuntimeException('No assessment question columns were found.');
        $seen = array(); $invalid = array();
        foreach ($rows as $rowNumber => $row) {
            if ((int)$rowNumber < 7) continue;
            $usn = strtoupper(trim((string)(isset($row[3]) ? $row[3] : '')));
            if ($usn === '' || !preg_match('/^(?=.*[A-Z])(?=.*\d)[A-Z0-9-]{5,80}$/', $usn)) continue;
            if (isset($seen[$usn])) throw new RuntimeException('The workbook repeats student USN ' . $usn . '. Remove duplicate student rows and retry.');
            $seen[$usn] = true;
            $data['students'][$usn] = trim((string)(isset($row[1]) ? $row[1] : ''));
            foreach ($columns as $col => $itemCode) {
                $rawMark = trim((string)(isset($row[$col]) ? $row[$col] : ''));
                if ($rawMark === '' || $rawMark === '-') continue;
                if (!is_numeric($rawMark)) throw new RuntimeException('A mark in ' . $component . ' is not numeric. Correct the workbook and retry.');
                $mark = (float)$rawMark; $max = $data['pending_items'][$itemCode]['max'];
                if ($mark < 0 || $mark > $max) { $invalid[] = 'row ' . (int)$rowNumber . ', question ' . $data['pending_items'][$itemCode]['question_label'] . ': mark ' . $mark . ' exceeds maximum ' . $max; continue; }
                $data['marks'][] = array('usn' => $usn, 'item_code' => $itemCode, 'marks' => $mark);
            }
        }
        if ($invalid) throw new RuntimeException('Correct marks outside question maxima before upload: ' . implode('; ', array_slice($invalid, 0, 8)) . (count($invalid) > 8 ? '; and more.' : '.'));
        if (!$data['students'] || !$data['marks']) throw new RuntimeException('No student marks were found. Check that student USNs are in column C and marks start on row 7.');
        return $data;
    }

    private static function parseCieSee(array $sheets, $component, $type)
    {
        $rows = $sheets['CIE_QP_REPORT'];
        $courseCode = self::parseCourseCode($sheets);
        if ($courseCode === '') throw new RuntimeException('The SEE course code could not be read from CIE_QP_REPORT.');
        $maxColumn = max(array_merge(array(1), array_keys(isset($rows[8]) ? $rows[8] : array())));
        $data = array('students' => array(), 'items' => array(), 'pending_items' => array(), 'marks' => array(), 'mappings' => array(), 'ratings' => array(), 'survey_aggregates' => array(), 'co_codes' => array(), 'program_codes' => array(), 'source_format' => 'SJEC CIE_QP_REPORT SEE', 'source_course_code' => $courseCode, 'source_course_title' => self::parseCourseTitle($sheets), 'source_components' => array((string)$component));
        $columns = array();
        for ($col = 2; $col <= $maxColumn; $col++) {
            $label = self::value($rows, 4, $col); $coText = self::value($rows, 7, $col); $max = self::value($rows, 8, $col);
            if ($label === '' && $coText === '' && $max === '') continue;
            if ($label === '' || !preg_match('/^\d+$/', $coText) || (int)$coText < 1 || !is_numeric($max) || (float)$max <= 0) throw new RuntimeException('SEE question column ' . AssessmentXlsxWorkbook::columnName($col) . ' needs a question label, CLO number, and positive maximum mark.');
            $co = 'CO' . (int)$coText; $code = 'SEE-' . AssessmentXlsxWorkbook::columnName($col) . '-' . preg_replace('/[^A-Z0-9_-]/i', '-', $label) . '-' . $co;
            $data['items'][$code] = array('code' => $code, 'type' => strtoupper($type), 'category' => substr($label, 0, 80), 'co' => $co, 'max' => (float)$max);
            $columns[$col] = $code; $data['co_codes'][$co] = $co;
        }
        if (!$columns) throw new RuntimeException('No mapped SEE question columns were found.');
        foreach ($rows as $rowNumber => $row) {
            if ((int)$rowNumber < 9) continue;
            $usn = strtoupper(trim((string)(isset($row[1]) ? $row[1] : '')));
            if ($usn === '' || !preg_match('/^(?=.*[A-Z])(?=.*\d)[A-Z0-9-]{5,80}$/', $usn)) continue;
            $data['students'][$usn] = '';
            foreach ($columns as $col => $code) {
                $markText = trim((string)(isset($row[$col]) ? $row[$col] : ''));
                if ($markText === '' || $markText === '-') continue;
                if (!is_numeric($markText) || (float)$markText < 0 || (float)$markText > $data['items'][$code]['max']) throw new RuntimeException('SEE mark for ' . $usn . ', question ' . $data['items'][$code]['category'] . ' must be between 0 and ' . $data['items'][$code]['max'] . '.');
                $data['marks'][] = array('usn' => $usn, 'item_code' => $code, 'marks' => (float)$markText);
            }
        }
        if (!$data['students'] || !$data['marks']) throw new RuntimeException('No SEE student marks were found in CIE_QP_REPORT.');
        $data['co_codes'] = array_values($data['co_codes']);
        return $data;
    }

    public static function parseSurvey($path)
    {
        $sheets = AssessmentXlsxWorkbook::read($path, false);
        foreach ($sheets as $name => $surveyRows) {
            if (strpos(strtolower(preg_replace('/[^a-z]/i', '', $name)), 'courseendsurveycesindir') !== false) {
                $data = array('students' => array(), 'ratings' => array(), 'survey_aggregates' => array(), 'source_course_code' => self::parseCourseCode($sheets), 'source_components' => array('SURVEY'));
                foreach (isset($surveyRows[1]) ? $surveyRows[1] : array() as $column => $rawCo) {
                    if ((int)$column < 2) continue;
                    $co = self::normalizeSurveyCo((string)$rawCo); $hasCounts = false;
                    for ($rowNumber = 7; $rowNumber <= 12; $rowNumber++) {
                        $ratingText = self::value($surveyRows, $rowNumber, 1); $countText = self::value($surveyRows, $rowNumber, $column);
                        if ($ratingText === '' && $countText === '') continue;
                        if (!is_numeric($ratingText) || (int)$ratingText < 0 || (int)$ratingText > 5 || (float)$ratingText !== (float)(int)$ratingText || !is_numeric($countText) || (int)$countText < 0 || (float)$countText !== (float)(int)$countText || ((int)$ratingText === 0 && (int)$countText > 0)) throw new RuntimeException('Survey counts for ' . $co . ' must use ratings 1–5 and non-negative whole counts. A zero-rating row is accepted only when its count is zero.');
                        if ((int)$countText > 0) { $data['survey_aggregates'][] = array('co' => $co, 'rating' => (int)$ratingText, 'count' => (int)$countText); $hasCounts = true; }
                    }
                    if (!$hasCounts) throw new RuntimeException('No course-end survey responses were found for ' . $co . '.');
                }
                if (!$data['survey_aggregates']) throw new RuntimeException('No course-end survey response counts were found.');
                return $data;
            }
        }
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
                if (!is_numeric($rating) || (int)$rating < 0 || (int)$rating > 5 || (float)$rating !== (float)(int)$rating || !is_numeric($count) || (int)$count < 0 || (float)$count !== (float)(int)$count || ((int)$rating === 0 && (int)$count > 0)) throw new RuntimeException('Survey counts must use ratings 1–5 and non-negative whole response counts. A zero-rating row is accepted only when its count is zero.');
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
        if (class_exists('AssessmentLegacyDbmsWorkbook') && AssessmentLegacyDbmsWorkbook::supports($path)) return AssessmentLegacyDbmsWorkbook::parseComponentMappings($path);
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
            $questionMappings = array();
            if (isset($sheets['QuestionMappings'])) {
                $questionRows = $sheets['QuestionMappings']; $header = isset($questionRows[1]) ? $questionRows[1] : array(); $columns = array();
                foreach ($header as $column => $value) $columns[strtolower(preg_replace('/[^a-z]/i', '', (string)$value))] = $column;
                foreach (array('component', 'question', 'co') as $required) if (!isset($columns[$required])) throw new RuntimeException('QuestionMappings needs Component, Question, and CO columns.');
                foreach ($questionRows as $rowNumber => $row) {
                    if ($rowNumber === 1) continue;
                    $rawComponent = trim((string)(isset($row[$columns['component']]) ? $row[$columns['component']] : ''));
                    $question = trim((string)(isset($row[$columns['question']]) ? $row[$columns['question']] : ''));
                    $rawCo = trim((string)(isset($row[$columns['co']]) ? $row[$columns['co']] : ''));
                    if ($rawComponent === '' && $question === '' && $rawCo === '') continue;
                    $slot = self::normalizeMappingComponent($rawComponent); $key = self::normalizeQuestionLabel($question); $co = self::normalizeSurveyCo($rawCo);
                    if ($key === '') throw new RuntimeException('QuestionMappings contains a blank question label.');
                    $questionMappings[$slot][$key][$co] = $co;
                }
            }
            $questionMappings = self::flattenQuestionMappings($questionMappings);
            $supplementalItems = self::parseSupplementalItems($sheets);
            $supplementalMarks = self::parseSupplementalMarks($sheets, $supplementalItems);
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
            // Later attainment sections repeat PO/PSO headers. Read the
            // contiguous CO rows below the matrix header, stopping at its
            // first blank or section heading.
            $matrixStarted = false;
            for ($rowNumber = 15; $rowNumber <= 60; $rowNumber++) {
                $row = isset($rows[$rowNumber]) ? $rows[$rowNumber] : array();
                $rawCo = trim((string)(isset($row[$coColumn]) ? $row[$coColumn] : ''));
                if ($rawCo === '') { if ($matrixStarted) break; continue; }
                if (!preg_match('/^\d{2}[A-Z]{2,}\d{2,}\.\d+$/i', $rawCo)) { if ($matrixStarted) break; continue; }
                $matrixStarted = true;
                $co = self::normalizeSurveyCo($rawCo);
                foreach ($targetColumns as $column => $target) {
                    $weight = isset($row[$column]) ? $row[$column] : '';
                    if ($weight === '' || $weight === '0') continue;
                    self::addMapping($mappings, $programCodes, $coCodes, $co, $target, $weight);
                }
            }
        }
        if (!$mappings) throw new RuntimeException('No CO-to-PO/PSO mapping weights were found.');
        $courseCode = self::parseCourseCode($sheets); $courseTitle = self::parseCourseTitle($sheets); $academicYear = '';
        if (isset($sheets['Course'])) {
            $courseRows = $sheets['Course']; $header = isset($courseRows[1]) ? $courseRows[1] : array(); $columns = array();
            foreach ($header as $column => $value) $columns[strtolower(preg_replace('/[^a-z]/i', '', (string)$value))] = $column;
            $row = isset($courseRows[2]) ? $courseRows[2] : array();
            if (isset($columns['coursecode'])) $courseCode = strtoupper(trim((string)(isset($row[$columns['coursecode']]) ? $row[$columns['coursecode']] : $courseCode)));
            if (isset($columns['coursename'])) $courseTitle = trim((string)(isset($row[$columns['coursename']]) ? $row[$columns['coursename']] : $courseTitle));
            if (isset($columns['academicyear'])) $academicYear = trim((string)(isset($row[$columns['academicyear']]) ? $row[$columns['academicyear']] : ''));
        }
        return array('mappings' => array_values($mappings), 'program_codes' => $programCodes, 'co_codes' => array_keys($coCodes), 'question_mappings' => isset($questionMappings) ? $questionMappings : array(), 'items' => isset($supplementalItems) ? $supplementalItems : array(), 'marks' => isset($supplementalMarks) ? $supplementalMarks : array(), 'source_course_code' => $courseCode, 'source_course_title' => $courseTitle, 'source_academic_year' => $academicYear);
    }

    private static function normalizeMappingComponent($component)
    {
        $key = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$component));
        $aliases = array('ia1' => 'ia1', 'ia2' => 'ia2', 'assignment' => 'assignment', 'agmt' => 'assignment', 'oaa' => 'oaa', 'otherassessment' => 'oaa');
        if (!isset($aliases[$key])) throw new RuntimeException('QuestionMappings component must be IA1, IA2, Assignment, or OAA.');
        return $aliases[$key];
    }

    private static function flattenQuestionMappings(array $nested)
    {
        $flat = array();
        foreach ($nested as $slot => $questions) foreach ($questions as $key => $cos) $flat[$slot][$key] = array_values($cos);
        return $flat;
    }

    private static function parseSupplementalItems(array $sheets)
    {
        if (!isset($sheets['SupplementalItems'])) return array();
        $rows = $sheets['SupplementalItems']; $header = isset($rows[1]) ? $rows[1] : array(); $columns = array();
        foreach ($header as $column => $value) $columns[strtolower(preg_replace('/[^a-z]/i', '', (string)$value))] = $column;
        foreach (array('itemcode', 'type', 'category', 'co', 'maxmarks') as $required) if (!isset($columns[$required])) throw new RuntimeException('SupplementalItems needs Item Code, Type, Category, CO, and Max Marks columns.');
        $items = array();
        foreach ($rows as $rowNumber => $row) {
            if ($rowNumber === 1) continue;
            $code = trim((string)(isset($row[$columns['itemcode']]) ? $row[$columns['itemcode']] : ''));
            if ($code === '') continue;
            $type = strtoupper(trim((string)(isset($row[$columns['type']]) ? $row[$columns['type']] : ''))); $category = trim((string)(isset($row[$columns['category']]) ? $row[$columns['category']] : ''));
            $co = self::normalizeSurveyCo(trim((string)(isset($row[$columns['co']]) ? $row[$columns['co']] : ''))); $max = isset($row[$columns['maxmarks']]) ? $row[$columns['maxmarks']] : '';
            if (!preg_match('/^[A-Z0-9_-]{1,80}$/i', $code) || !in_array($type, array('FORMATIVE', 'SUMMATIVE'), true) || $category === '' || !is_numeric($max) || (float)$max <= 0) throw new RuntimeException('A SupplementalItems row has invalid values.');
            $items[$code] = array('code' => $code, 'type' => $type, 'category' => substr($category, 0, 80), 'co' => $co, 'max' => (float)$max);
        }
        return $items;
    }

    private static function parseSupplementalMarks(array $sheets, array $items)
    {
        if (!isset($sheets['SupplementalMarks'])) return array();
        $rows = $sheets['SupplementalMarks']; $header = isset($rows[1]) ? $rows[1] : array(); $columns = array();
        foreach ($header as $column => $value) $columns[strtolower(preg_replace('/[^a-z]/i', '', (string)$value))] = $column;
        foreach (array('itemcode', 'usn', 'marks') as $required) if (!isset($columns[$required])) throw new RuntimeException('SupplementalMarks needs Item Code, USN, and Marks columns.');
        $marks = array(); $seen = array();
        foreach ($rows as $rowNumber => $row) {
            if ($rowNumber === 1) continue;
            $code = trim((string)(isset($row[$columns['itemcode']]) ? $row[$columns['itemcode']] : '')); $usn = strtoupper(trim((string)(isset($row[$columns['usn']]) ? $row[$columns['usn']] : ''))); $mark = isset($row[$columns['marks']]) ? $row[$columns['marks']] : '';
            if ($code === '' && $usn === '' && $mark === '') continue;
            if (!isset($items[$code]) || !preg_match('/^(?=.*[A-Z])(?=.*\d)[A-Z0-9-]{5,80}$/', $usn) || !is_numeric($mark) || (float)$mark < 0 || (float)$mark > $items[$code]['max']) throw new RuntimeException('A SupplementalMarks row references an unknown item, invalid USN, or out-of-range mark.');
            $key = $usn . '|' . $code; if (isset($seen[$key])) throw new RuntimeException('SupplementalMarks repeats a student/item mark.'); $seen[$key] = true;
            $marks[] = array('usn' => $usn, 'item_code' => $code, 'marks' => (float)$mark);
        }
        return $marks;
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

    public static function combine(array $parts, $requireQuestionMappings = false)
    {
        $data = array('students' => array(), 'items' => array(), 'marks' => array(), 'mappings' => array(), 'ratings' => array(), 'survey_aggregates' => array(), 'co_codes' => array(), 'required_co_codes' => array(), 'program_codes' => array(), 'source_format' => 'SJEC component bundle', 'source_course_code' => '', 'source_course_title' => '', 'source_components' => array());
        $markKeys = array(); $ratingKeys = array(); $mappingKeys = array(); $pendingItems = array(); $pendingMarks = array(); $questionMappings = array();
        foreach ($parts as $component => $part) {
            if (!empty($part['source_course_code'])) {
                $code = strtoupper((string)$part['source_course_code']);
                if ($data['source_course_code'] !== '' && $data['source_course_code'] !== $code) throw new RuntimeException('The uploaded files belong to different course codes (' . $data['source_course_code'] . ' and ' . $code . '). Use files for one course offering.');
                $data['source_course_code'] = $code;
            }
            if (!empty($part['source_course_title']) && $data['source_course_title'] === '') $data['source_course_title'] = (string)$part['source_course_title'];
            if (!empty($part['source_academic_year'])) $data['source_academic_year'] = (string)$part['source_academic_year'];
            foreach (isset($part['source_expected_direct']) ? $part['source_expected_direct'] : array() as $co => $value) $data['source_expected_direct'][$co] = (float)$value;
            foreach (isset($part['source_expected_indirect']) ? $part['source_expected_indirect'] : array() as $co => $value) $data['source_expected_indirect'][$co] = (float)$value;
            foreach (isset($part['question_mappings']) ? $part['question_mappings'] : array() as $slot => $questions) foreach ($questions as $questionKey => $cos) $questionMappings[$slot][$questionKey] = $cos;
            $data['source_components'][] = (string)$component;
            foreach (isset($part['students']) ? $part['students'] : array() as $usn => $name) {
                if (isset($data['students'][$usn]) && $data['students'][$usn] !== '' && $name !== '' && $data['students'][$usn] !== $name) throw new RuntimeException('Student ' . $usn . ' has different names across the uploaded files.');
                if (!isset($data['students'][$usn]) || $data['students'][$usn] === '') $data['students'][$usn] = $name;
            }
            foreach (isset($part['items']) ? $part['items'] : array() as $itemCode => $item) {
                if (isset($data['items'][$itemCode])) throw new RuntimeException('Duplicate assessment item code ' . $itemCode . ' across uploads.');
                if (empty($item['co'])) { $pendingItems[$itemCode] = $item; continue; }
                $data['items'][$itemCode] = $item;
                $data['co_codes'][$item['co']] = $item['co'];
                $data['required_co_codes'][$item['co']] = $item['co'];
            }
            foreach (isset($part['marks']) ? $part['marks'] : array() as $mark) {
                if (isset($pendingItems[$mark['item_code']]) || isset($part['pending_items'][$mark['item_code']])) continue;
                if (!isset($data['students'][$mark['usn']])) $data['students'][$mark['usn']] = '';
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
            foreach (isset($part['pending_items']) ? $part['pending_items'] : array() as $itemCode => $item) {
                if (isset($pendingItems[$itemCode]) || isset($data['items'][$itemCode])) throw new RuntimeException('Duplicate assessment item code ' . $itemCode . ' across uploads.');
                $pendingItems[$itemCode] = $item;
            }
            foreach (isset($part['marks']) ? $part['marks'] : array() as $mark) {
                if (isset($pendingItems[$mark['item_code']])) $pendingMarks[$mark['item_code']][] = $mark;
            }
            foreach (isset($part['ratings']) ? $part['ratings'] : array() as $rating) {
                $key = $rating['usn'] . '|' . $rating['co'];
                if (isset($ratingKeys[$key])) throw new RuntimeException('A student has duplicate survey ratings for the same CO.');
                $ratingKeys[$key] = true; $data['ratings'][] = $rating;
                if (!isset($data['students'][$rating['usn']])) $data['students'][$rating['usn']] = '';
            }
            foreach (isset($part['survey_aggregates']) ? $part['survey_aggregates'] : array() as $aggregate) $data['survey_aggregates'][] = $aggregate;
        }
        $unmapped = array();
        foreach ($pendingItems as $rawCode => $item) {
            $slot = isset($item['component_slot']) ? $item['component_slot'] : '';
            $key = isset($item['question_key']) ? $item['question_key'] : '';
            $cos = isset($questionMappings[$slot][$key]) ? $questionMappings[$slot][$key] : array();
            if (!$cos) { $unmapped[] = strtoupper($slot) . ' question ' . (isset($item['question_label']) ? $item['question_label'] : $rawCode); continue; }
            foreach ($cos as $co) {
                $co = strtoupper(trim((string)$co));
                if (!preg_match('/^CO\d+$/', $co)) throw new RuntimeException('Question-to-CO mapping contains an invalid outcome code for ' . $rawCode . '.');
                $code = $rawCode . '-' . $co;
                $mappedItem = $item; $mappedItem['code'] = $code; $mappedItem['co'] = $co; unset($mappedItem['component_slot'], $mappedItem['question_key'], $mappedItem['question_label']);
                $data['items'][$code] = $mappedItem; $data['co_codes'][$co] = $co; $data['required_co_codes'][$co] = $co;
                foreach (isset($pendingMarks[$rawCode]) ? $pendingMarks[$rawCode] : array() as $mark) {
                    if (!isset($data['students'][$mark['usn']])) $data['students'][$mark['usn']] = '';
                    $keyMark = $mark['usn'] . '|' . $code;
                    if (isset($markKeys[$keyMark])) throw new RuntimeException('A student/item mark is duplicated across the uploaded files.');
                    $markKeys[$keyMark] = true; $data['marks'][] = array('usn' => $mark['usn'], 'item_code' => $code, 'marks' => $mark['marks']);
                }
            }
        }
        $data['unmapped_questions'] = $unmapped;
        if ($requireQuestionMappings && $unmapped) throw new RuntimeException('The CO–PO/PSO matrix is valid, but it does not say which IA1, IA2, Assignment, and OAA questions assess each CO. Upload the 22AIM43 mapping pack from the link on this page; you do not need to upload the full assessment workbook.');
        foreach ($data['mappings'] as $mapping) {
            if (!isset($data['co_codes'][$mapping['co']]) && !$unmapped) throw new RuntimeException('The mapping workbook includes ' . $mapping['co'] . ', but no uploaded assessment question maps to that CO.');
        }
        $data['co_codes'] = array_values($data['co_codes']);
        $data['required_co_codes'] = array_values($data['required_co_codes']);
        if (count($data['marks']) > 200000) throw new RuntimeException('The assessment bundle has more than 200,000 mark entries.');
        return $data;
    }
}
