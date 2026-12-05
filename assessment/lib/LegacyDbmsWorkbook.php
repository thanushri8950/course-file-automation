<?php
require_once __DIR__ . '/XlsxWorkbook.php';

/** Adapter for the known SJEC DBMS course-file workbook layout. */
final class AssessmentLegacyDbmsWorkbook
{
    private static $requiredSheets = array(
        'PO & PSO Attainment', 'CO Attainment - Direct', 'Course End Survey (CES) - Indir',
        'Summative Assessment', 'End Exam', 'Formative Assessment', 'IA', 'Assignment',
        'Other Assessment', 'Lab IA', 'Lab Performance'
    );

    public static function supports($path)
    {
        $sheets = AssessmentXlsxWorkbook::read($path, false);
        foreach (self::$requiredSheets as $name) if (!isset($sheets[$name])) return false;
        return true;
    }

    private static function cell(array $sheets, $sheet, $row, $column)
    {
        return isset($sheets[$sheet][$row][$column]) ? trim((string)$sheets[$sheet][$row][$column]) : '';
    }

    private static function cleanCode($value)
    {
        return strtoupper(preg_replace('/\s+/', '', trim((string)$value)));
    }

    private static function codeNumber($value, $sheet, $column)
    {
        $value = trim((string)$value);
        if ($value === '') return array();
        if (is_numeric($value)) {
            $number = (float)$value;
            if ($number > 1000) throw new RuntimeException($sheet . ' mapping at column ' . $column . ' looks like an Excel date value; correct the CO mapping before import.');
            if ($number <= 0 || floor($number) !== $number) throw new RuntimeException($sheet . ' mapping at column ' . $column . ' is ambiguous. Use whole CO numbers separated by commas, such as 1,2.');
            return array((int)$number);
        }
        if (!preg_match('/^\s*\d+(?:\s*,\s*\d+)*\s*$/', $value)) {
            throw new RuntimeException($sheet . ' mapping at column ' . $column . ' is ambiguous. Use whole CO numbers separated by commas, such as 1,2.');
        }
        return array_map('intval', preg_split('/\s*,\s*/', trim($value)));
    }

    private static function firstDataRow($sheet)
    {
        if ($sheet === 'End Exam') return 8;
        if ($sheet === 'IA') return 9;
        if ($sheet === 'Assignment') return 9;
        if ($sheet === 'Other Assessment') return 10;
        if ($sheet === 'Lab IA') return 9;
        return 11; // Lab Performance
    }

    private static function assessmentColumns($sheet)
    {
        if ($sheet === 'End Exam') return array(2, 3, 4, 5, 9, 'SUMMATIVE');
        if ($sheet === 'IA') return array(2, 4, 5, 6, 9, 'FORMATIVE');
        if ($sheet === 'Assignment') return array(2, 4, 5, 6, 9, 'FORMATIVE');
        if ($sheet === 'Other Assessment') return array(3, 5, 6, 7, 10, 'FORMATIVE');
        if ($sheet === 'Lab IA') return array(2, 4, 5, 6, 9, 'FORMATIVE');
        return array(3, 5, 7, 8, 10, 'FORMATIVE'); // Lab Performance
    }

    public static function parse($path)
    {
        $sheets = AssessmentXlsxWorkbook::read($path, false);
        foreach (self::$requiredSheets as $name) if (!isset($sheets[$name])) throw new RuntimeException('This workbook does not match the supported SJEC DBMS workbook layout. Use the SJEC input template or the provided DBMS workbook.');

        $meta = self::cell($sheets, 'PO & PSO Attainment', 4, 3);
        if (!preg_match('/(\d{2}[A-Z]{2,}\d{2,})/', strtoupper($meta), $match)) throw new RuntimeException('The DBMS workbook course code could not be read from the course title cell.');
        $prefix = $match[1];
        $coCodes = array();
        for ($i = 1; $i <= 20; $i++) {
            $candidate = $prefix . '.' . $i;
            if (self::cell($sheets, 'CO Attainment - Direct', $i + 4, 1) === $candidate) $coCodes[] = $candidate;
        }
        if (!$coCodes) throw new RuntimeException('No course outcomes were found in the direct attainment summary.');
        $coNumbers = array(); foreach ($coCodes as $code) $coNumbers[(int)substr($code, strrpos($code, '.') + 1)] = $code;
        $expectedDirect = array();
        foreach ($coCodes as $code) {
            $rowNumber = 4 + (int)substr($code, strrpos($code, '.') + 1);
            $value = self::cell($sheets, 'CO Attainment - Direct', $rowNumber, 4);
            if (is_numeric($value)) $expectedDirect[$code] = (float)$value;
        }
        $expectedIndirect = array();
        for ($col = 2; $col <= 7; $col++) {
            $code = self::cleanCode(self::cell($sheets, 'Course End Survey (CES) - Indir', 1, $col));
            $value = self::cell($sheets, 'Course End Survey (CES) - Indir', 6, $col);
            if (in_array($code, $coCodes, true) && is_numeric($value)) $expectedIndirect[$code] = (float)$value;
        }

        $students = array(); $items = array(); $marks = array(); $seenMarks = array(); $warnings = array();
        $sourceSheets = array('End Exam', 'IA', 'Assignment', 'Other Assessment', 'Lab IA', 'Lab Performance');
        foreach ($sourceSheets as $sheet) {
            list($coRow, $itemRow, $maxRow, $firstStudentRow, $lastStudentRow, $type) = self::assessmentColumns($sheet);
            $maxColumn = 0;
            foreach (isset($sheets[$sheet]) ? $sheets[$sheet] : array() as $row) foreach ($row as $col => $value) $maxColumn = max($maxColumn, (int)$col);
            $labels = array(); $columnCos = array();
            for ($col = 4; $col <= $maxColumn; $col++) {
                $label = self::cell($sheets, $sheet, 1, $col);
                if ($label === '' && $sheet === 'Other Assessment') $label = self::cell($sheets, $sheet, 2, $col);
                if ($label === '' && $sheet === 'Lab Performance') $label = self::cell($sheets, $sheet, 2, $col);
                if ($label === '') $label = self::cell($sheets, $sheet, $itemRow, $col);
                $max = self::cell($sheets, $sheet, $maxRow, $col);
                if ($label === '' || !is_numeric($max) || (float)$max <= 0) continue;
                try {
                    $mapped = self::codeNumber(self::cell($sheets, $sheet, $coRow, $col), $sheet, AssessmentXlsxWorkbook::columnName($col));
                } catch (RuntimeException $exception) {
                    $warnings[] = $exception->getMessage();
                    continue;
                }
                if (!$mapped) {
                    $warnings[] = $sheet . ' column ' . AssessmentXlsxWorkbook::columnName($col) . ' has marks metadata but no CO mapping; that column must be mapped before import.';
                    continue;
                }
                foreach ($mapped as $number) {
                    if (!isset($coNumbers[$number])) throw new RuntimeException($sheet . ' column ' . AssessmentXlsxWorkbook::columnName($col) . ' maps to CO' . $number . ', which is absent from the course outcome list.');
                    $code = $sheet . '-' . AssessmentXlsxWorkbook::columnName($col) . '-' . $coNumbers[$number];
                    $items[$code] = array('code' => $code, 'type' => $type, 'category' => substr($label, 0, 80), 'co' => $coNumbers[$number], 'max' => (float)$max);
                    $labels[$col] = $code;
                    $columnCos[$col] = $coNumbers[$number];
                }
            }
            $firstRow = self::firstDataRow($sheet);
            foreach ($sheets[$sheet] as $rowNumber => $row) {
                if ($rowNumber < $firstRow) continue;
                $usn = strtoupper(trim((string)(isset($row[1]) ? $row[1] : '')));
                $name = trim((string)(isset($row[2]) ? $row[2] : ''));
                if ($usn === '' || $name === '' || !preg_match('/^[A-Z0-9-]{5,80}$/', $usn)) continue;
                $students[$usn] = $name;
                foreach ($labels as $col => $itemCode) {
                    $scoreText = isset($row[$col]) ? trim((string)$row[$col]) : '';
                    if ($scoreText === '' || $scoreText === '-') continue;
                    if (!is_numeric($scoreText)) throw new RuntimeException($sheet . ' contains a non-numeric mark in a score cell. Correct the workbook and retry.');
                    $score = (float)$scoreText;
                    if ($score < 0 || $score > $items[$itemCode]['max']) {
                        $warnings[] = $sheet . ' cell ' . AssessmentXlsxWorkbook::columnName($col) . $rowNumber . ' contains a mark outside its item maximum.';
                        continue;
                    }
                    $key = $usn . '|' . $itemCode;
                    if (isset($seenMarks[$key])) throw new RuntimeException('The workbook repeats a student and assessment item. Check its worksheet layout before import.');
                    $seenMarks[$key] = true;
                    $marks[] = array('usn' => $usn, 'item_code' => $itemCode, 'marks' => $score);
                }
            }
        }
        if (!$students || !$items || !$marks) throw new RuntimeException('No usable student assessment marks were found in the DBMS workbook.');
        if ($warnings) throw new RuntimeException('DBMS workbook needs review before import: ' . implode(' ', array_slice(array_unique($warnings), 0, 12)) . ' No workbook data was saved.');

        $programCodes = array(); $mappings = array();
        $targetCodes = array(); $expectedProgram = array();
        for ($col = 2; $col <= 14; $col++) {
            $target = self::cleanCode(self::cell($sheets, 'PO & PSO Attainment', 14, $col));
            if (!preg_match('/^(PO|PSO)\d+$/', $target)) continue;
            $targetCodes[$col] = $target;
            $programCodes[$target] = strpos($target, 'PSO') === 0 ? 'PSO' : 'PO';
            foreach (array('direct' => 9, 'indirect' => 10) as $measure => $summaryRow) {
                $summaryValue = self::cell($sheets, 'PO & PSO Attainment', $summaryRow, $col);
                if (is_numeric($summaryValue)) $expectedProgram[$target][$measure] = (float)$summaryValue;
            }
        }
        foreach ($coCodes as $code) {
            $rowNumber = 14 + (int)substr($code, strrpos($code, '.') + 1);
            foreach ($targetCodes as $col => $target) {
                $weight = self::cell($sheets, 'PO & PSO Attainment', $rowNumber, $col);
                if ($weight === '' || !is_numeric($weight) || (float)$weight <= 0) continue;
                if ((float)$weight > 3) throw new RuntimeException('A CO-to-PO/PSO mapping weight is outside the supported 1–3 range.');
                $mappings[] = array('co' => $code, 'target' => $target, 'weight' => (float)$weight);
            }
        }
        if (!$mappings) throw new RuntimeException('No CO-to-PO/PSO mappings were found in the DBMS workbook.');

        $aggregates = array();
        $surveySheet = 'Course End Survey (CES) - Indir';
        for ($col = 2; $col <= 7; $col++) {
            $co = self::cleanCode(self::cell($sheets, $surveySheet, 1, $col));
            if (!in_array($co, $coCodes, true)) continue;
            for ($row = 7; $row <= 11; $row++) {
                $rating = self::cell($sheets, $surveySheet, $row, 1);
                $count = self::cell($sheets, $surveySheet, $row, $col);
                if (!is_numeric($rating) || !is_numeric($count) || (int)$count < 0) continue;
                if ((int)$count > 0) $aggregates[] = array('co' => $co, 'rating' => (int)$rating, 'count' => (int)$count);
            }
        }
        if (!$aggregates) throw new RuntimeException('Course-end survey rating counts were not found.');

        return array(
            'students' => $students, 'items' => $items, 'marks' => $marks, 'mappings' => $mappings,
            'ratings' => array(), 'survey_aggregates' => $aggregates, 'co_codes' => $coCodes,
            'program_codes' => $programCodes, 'source_format' => 'SJEC DBMS workbook',
            'source_course_code' => $prefix,
            'source_course_title' => trim(str_replace($match[1], '', $meta)),
            'source_academic_year' => self::cell($sheets, 'PO & PSO Attainment', 5, 3),
            'source_expected_direct' => $expectedDirect, 'source_expected_indirect' => $expectedIndirect,
            'source_expected_program' => $expectedProgram
        );
    }
}
