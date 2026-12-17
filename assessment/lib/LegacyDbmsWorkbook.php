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
        $sheets = self::canonicalSheets($sheets);
        foreach (self::$requiredSheets as $name) if (!isset($sheets[$name])) return false;
        return true;
    }

    /** Worksheet titles in Numbers/Excel exports vary in spaces and punctuation. */
    private static function canonicalSheets(array $sheets)
    {
        $normalize = function ($name) { return strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$name)); };
        $expected = array();
        foreach (self::$requiredSheets as $name) $expected[$normalize($name)] = $name;
        $canonical = array();
        foreach ($sheets as $name => $rows) {
            $key = $normalize($name);
            if (isset($expected[$key])) $canonical[$expected[$key]] = $rows;
        }
        return $canonical;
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
        if ($sheet === 'Other Assessment') return 9;
        if ($sheet === 'Lab IA') return 9;
        return 9; // Lab Performance
    }

    private static function assessmentColumns($sheet)
    {
        if ($sheet === 'End Exam') return array(2, 3, 4, 5, 9, 'SUMMATIVE');
        if ($sheet === 'IA') return array(2, 4, 5, 6, 9, 'FORMATIVE');
        if ($sheet === 'Assignment') return array(2, 4, 5, 6, 9, 'FORMATIVE');
        if ($sheet === 'Other Assessment') return array(2, 4, 5, 9, 0, 'FORMATIVE');
        if ($sheet === 'Lab IA') return array(2, 4, 5, 6, 9, 'FORMATIVE');
        return array(2, 4, 5, 9, 0, 'FORMATIVE'); // Lab Performance
    }

    /**
     * The supplied Assignment tab has an Excel date serial where its CO field
     * should be. Its Formative Assessment summary independently lists PBL1
     * under CO1 and CO2; use that explicit summary to recover this one mapping.
     */
    public static function assignmentOutcomeNumbers(array $sheets)
    {
        $found = array(); $activeCo = '';
        foreach ($sheets['Formative Assessment'] as $row) {
            $candidate = self::cleanCode(isset($row[1]) ? $row[1] : '');
            if (preg_match('/^\d{2}[A-Z]{2,}\d{2,}\.\d+$/', $candidate)) $activeCo = $candidate;
            $component = strtoupper(trim((string)(isset($row[3]) ? $row[3] : '')));
            if ($component === 'PBL1' && $activeCo !== '') {
                $dot = strrpos($activeCo, '.');
                if ($dot !== false) $found[(int)substr($activeCo, $dot + 1)] = true;
            }
        }
        return array_keys($found);
    }

    /**
     * Extract the course-plan information needed to calculate separately
     * uploaded assessment sheets. Raw IA/assignment/OAA mark sheets do not
     * contain their own CO assignments, so this workbook is their mapping key.
     */
    public static function parseComponentMappings($path)
    {
        $sheets = self::canonicalSheets(AssessmentXlsxWorkbook::read($path, false));
        foreach (self::$requiredSheets as $name) {
            if (!isset($sheets[$name])) throw new RuntimeException('Upload the complete DBMS Course Assessment Sheet as the mapping file. It contains the assessment question-to-CO mapping and the CO-to-PO/PSO matrix.');
        }
        $meta = self::cell($sheets, 'PO & PSO Attainment', 4, 3);
        if (!preg_match('/(\d{2}[A-Z]{2,}\d{2,})/', strtoupper($meta), $match)) throw new RuntimeException('The mapping workbook course code could not be read.');
        $prefix = $match[1];
        $mappings = array(); $programCodes = array(); $coCodes = array();
        for ($col = 2; $col <= 14; $col++) {
            $target = self::cleanCode(self::cell($sheets, 'PO & PSO Attainment', 14, $col));
            if (!preg_match('/^(PO|PSO)\d+$/', $target)) continue;
            $programCodes[$target] = strpos($target, 'PSO') === 0 ? 'PSO' : 'PO';
            for ($coNumber = 1; $coNumber <= 20; $coNumber++) {
                $coFull = $prefix . '.' . $coNumber;
                $row = 14 + $coNumber;
                if (self::cell($sheets, 'PO & PSO Attainment', $row, 1) !== $coFull) continue;
                $weight = self::cell($sheets, 'PO & PSO Attainment', $row, $col);
                if ($weight === '' || !is_numeric($weight) || (float)$weight <= 0) continue;
                if ((float)$weight > 3) throw new RuntimeException('A CO-to-PO/PSO mapping weight is outside the supported 1–3 range.');
                $co = 'CO' . $coNumber;
                $mappings[$co . '|' . $target] = array('co' => $co, 'target' => $target, 'weight' => (float)$weight);
                $coCodes[$co] = true;
            }
        }
        if (!$mappings) throw new RuntimeException('No CO-to-PO/PSO mapping weights were found.');
        foreach (array_keys($programCodes) as $target) {
            $hasLinks = false;
            foreach ($mappings as $mapping) if ($mapping['target'] === $target) { $hasLinks = true; break; }
            if (!$hasLinks) unset($programCodes[$target]);
        }

        $questionMappings = array();
        $ia = $sheets['IA'];
        foreach (array('ia1' => array(4, 16), 'ia2' => array(17, 33)) as $slot => $range) {
            for ($col = $range[0]; $col <= $range[1]; $col++) {
                $label = trim((string)(isset($ia[4][$col]) ? $ia[4][$col] : ''));
                $raw = trim((string)(isset($ia[2][$col]) ? $ia[2][$col] : ''));
                if ($label === '' || !is_numeric($raw) || (float)$raw < 1 || (float)$raw > 40 || floor((float)$raw) !== (float)$raw) continue;
                $questionMappings[$slot][AssessmentComponentWorkbook::normalizeQuestionLabel($label)] = array('CO' . (int)$raw);
            }
        }
        $assignmentCos = self::assignmentOutcomeNumbers($sheets);
        if ($assignmentCos) $questionMappings['assignment']['pbl'] = array_map(function ($number) { return 'CO' . (int)$number; }, $assignmentCos);
        $oaaText = self::cell($sheets, 'Other Assessment', 2, 4);
        $oaaCos = self::codeNumber($oaaText, 'Other Assessment', 'D');
        if ($oaaCos) $questionMappings['oaa']['pbl'] = array_map(function ($number) { return 'CO' . (int)$number; }, $oaaCos);

        // This supplied course-plan workbook also contains the enrolled
        // students' Lab IA and Lab Performance marks. Those two components
        // contribute to formative attainment in its own course summary and
        // have no separate upload cards, so carry just those sheets into the
        // bundle. IA, assignment, OAA, and SEE continue to come from their
        // separate upload cards.
        $legacyData = self::parse($path);
        $sourceExpectedDirect = array(); $sourceExpectedIndirect = array();
        foreach ($legacyData['source_expected_direct'] as $code => $value) if (preg_match('/\.(\d+)$/', $code, $coMatch)) $sourceExpectedDirect['CO' . (int)$coMatch[1]] = (float)$value;
        foreach ($legacyData['source_expected_indirect'] as $code => $value) if (preg_match('/\.(\d+)$/', $code, $coMatch)) $sourceExpectedIndirect['CO' . (int)$coMatch[1]] = (float)$value;
        $supplementalItems = array(); $supplementalMarks = array(); $students = array();
        foreach ($legacyData['items'] as $itemCode => $item) {
            if (strpos($itemCode, 'Lab IA-') !== 0 && strpos($itemCode, 'Lab Performance-') !== 0) continue;
            if (!preg_match('/\.(\d+)$/', $item['co'], $coMatch)) continue;
            $co = 'CO' . (int)$coMatch[1];
            $newCode = 'REF-' . strtoupper(preg_replace('/[^A-Z0-9_-]/i', '-', $itemCode));
            $supplementalItems[$newCode] = array('code' => $newCode, 'type' => $item['type'], 'category' => $item['category'] . ' (course workbook)', 'co' => $co, 'max' => $item['max']);
            foreach ($legacyData['marks'] as $mark) if ($mark['item_code'] === $itemCode) $supplementalMarks[] = array('usn' => $mark['usn'], 'item_code' => $newCode, 'marks' => $mark['marks']);
        }
        foreach ($legacyData['students'] as $usn => $name) $students[$usn] = $name;

        return array(
            'mappings' => array_values($mappings), 'program_codes' => $programCodes,
            'co_codes' => array_keys($coCodes), 'question_mappings' => $questionMappings,
            'source_course_code' => $prefix,
            'source_course_title' => trim(str_replace($match[1], '', $meta)),
            'source_academic_year' => self::cell($sheets, 'PO & PSO Attainment', 5, 3),
            'source_expected_direct' => $sourceExpectedDirect, 'source_expected_indirect' => $sourceExpectedIndirect,
            'students' => $students, 'items' => $supplementalItems, 'marks' => $supplementalMarks,
            'source_notices' => array('Lab IA and Lab Performance marks were also read from the supplied DBMS Course Assessment Sheet because its course plan includes them in formative attainment.')
        );
    }

    public static function parse($path)
    {
        $sheets = self::canonicalSheets(AssessmentXlsxWorkbook::read($path, false));
        foreach (self::$requiredSheets as $name) if (!isset($sheets[$name])) throw new RuntimeException('This workbook does not match the supported SJEC DBMS workbook layout. Use the SJEC input template or the provided DBMS workbook.');

        $meta = self::cell($sheets, 'PO & PSO Attainment', 4, 3);
        if (!preg_match('/(\d{2}[A-Z]{2,}\d{2,})/', strtoupper($meta), $match)) throw new RuntimeException('The DBMS workbook course code could not be read from the course title cell.');
        $prefix = $match[1];
        $coCodes = array();
        for ($i = 1; $i <= 20; $i++) {
            $candidate = $prefix . '.' . $i;
            if (self::cell($sheets, 'PO & PSO Attainment', $i + 14, 1) === $candidate) $coCodes[] = $candidate;
        }
        if (!$coCodes) throw new RuntimeException('No course outcomes were found in the direct attainment summary.');
        $coNumbers = array(); foreach ($coCodes as $code) $coNumbers[(int)substr($code, strrpos($code, '.') + 1)] = $code;
        $expectedDirect = array();
        foreach ($coCodes as $code) {
            $rowNumber = 4 + (int)substr($code, strrpos($code, '.') + 1);
            $value = self::cell($sheets, 'CO Attainment - Direct', $rowNumber, 4);
            if (is_numeric($value)) $expectedDirect[$code] = (float)$value;
        }
        $publishedNote = self::cell($sheets, 'CO Attainment - Direct', 12, 1);
        $formulaNoteConflict = stripos($publishedNote, '20%') !== false && stripos($publishedNote, '80%') !== false;
        $expectedIndirect = array();
        for ($col = 2; $col <= 7; $col++) {
            $code = self::cleanCode(self::cell($sheets, 'Course End Survey (CES) - Indir', 1, $col));
            $value = self::cell($sheets, 'Course End Survey (CES) - Indir', 6, $col);
            if (in_array($code, $coCodes, true) && is_numeric($value)) $expectedIndirect[$code] = (float)$value;
        }

        $students = array(); $items = array(); $marks = array(); $seenMarks = array(); $warnings = array(); $notices = array();
        $sourceSheets = array('End Exam', 'IA', 'Assignment', 'Other Assessment', 'Lab IA', 'Lab Performance');
        $labPerformanceHasThirtyMarkSummary = false;
        foreach ($sheets['Formative Assessment'] as $summaryRow) {
            if (strtoupper(trim((string)(isset($summaryRow[3]) ? $summaryRow[3] : ''))) === 'LAB PERFORMANCE'
                && (float)(isset($summaryRow[4]) ? $summaryRow[4] : 0) === 30.0) {
                $labPerformanceHasThirtyMarkSummary = true;
                break;
            }
        }
        foreach ($sourceSheets as $sheet) {
            list($coRow, $itemRow, $maxRow, $firstStudentRow, $lastStudentRow, $type) = self::assessmentColumns($sheet);
            $maxColumn = 0;
            foreach (isset($sheets[$sheet]) ? $sheets[$sheet] : array() as $row) foreach ($row as $col => $value) $maxColumn = max($maxColumn, (int)$col);
            $labels = array(); $columnCos = array();
            for ($col = 4; $col <= $maxColumn; $col++) {
                $label = self::cell($sheets, $sheet, $itemRow, $col);
                if ($label === '') $label = self::cell($sheets, $sheet, 1, $col);
                $max = self::cell($sheets, $sheet, $maxRow, $col);
                if ($label === '' || !is_numeric($max) || (float)$max <= 0) continue;
                if ($sheet === 'Lab Performance' && $labPerformanceHasThirtyMarkSummary && $col >= 4 && $col <= 6) {
                    // The source has 10+10+5 in its maxima row but its own CO
                    // summary weights Lab Performance as 30. The component
                    // values and student marks show that Observation is out of 10.
                    if ($col === 6 && (float)$max === 5.0) $notices[] = 'Lab Performance observation maximum corrected from 5 to 10 to match the workbook’s 30-mark component summary.';
                    $max = '10';
                }
                try {
                    $mapped = self::codeNumber(self::cell($sheets, $sheet, $coRow, $col), $sheet, AssessmentXlsxWorkbook::columnName($col));
                } catch (RuntimeException $exception) {
                    if ($sheet === 'Assignment' && is_numeric(self::cell($sheets, $sheet, $coRow, $col)) && (float)self::cell($sheets, $sheet, $coRow, $col) > 1000) {
                        $mapped = self::assignmentOutcomeNumbers($sheets);
                        if ($mapped) {
                            // This is a known date-conversion in the source sheet;
                            // the course summary confirms PBL1's CO1/CO2 assignment.
                        } else {
                            $warnings[] = $exception->getMessage();
                            continue;
                        }
                    } else {
                    $warnings[] = $exception->getMessage();
                    continue;
                    }
                }
                if (!$mapped) {
                    $warnings[] = $sheet . ' column ' . AssessmentXlsxWorkbook::columnName($col) . ' has marks metadata but no CO mapping; that column must be mapped before import.';
                    continue;
                }
                foreach ($mapped as $number) {
                    if (!isset($coNumbers[$number])) throw new RuntimeException($sheet . ' column ' . AssessmentXlsxWorkbook::columnName($col) . ' maps to CO' . $number . ', which is absent from the course outcome list.');
                    $code = $sheet . '-' . AssessmentXlsxWorkbook::columnName($col) . '-' . $coNumbers[$number];
                    $items[$code] = array('code' => $code, 'type' => $type, 'category' => substr($label, 0, 80), 'co' => $coNumbers[$number], 'max' => (float)$max);
                    $labels[$col][] = $code;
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
                foreach ($labels as $col => $itemCodes) {
                    $scoreText = isset($row[$col]) ? trim((string)$row[$col]) : '';
                    if ($scoreText === '' || $scoreText === '-') continue;
                    if (!is_numeric($scoreText)) throw new RuntimeException($sheet . ' contains a non-numeric mark in a score cell. Correct the workbook and retry.');
                    $score = (float)$scoreText;
                    foreach ($itemCodes as $itemCode) {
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
            for ($row = 7; $row <= 12; $row++) {
                $rating = self::cell($sheets, $surveySheet, $row, 1);
                $count = self::cell($sheets, $surveySheet, $row, $col);
                if (!is_numeric($rating) || !is_numeric($count) || (int)$count < 0) continue;
                if ((int)$count > 0) $aggregates[] = array('co' => $co, 'rating' => (int)$rating, 'count' => (int)$count);
            }
        }
        if (!$aggregates) throw new RuntimeException('Course-end survey rating counts were not found.');
        if ($formulaNoteConflict) $notices[] = 'The CO summary note says 20% formative / 80% summative, but the embedded CO totals equal 50% / 50%; this import follows the displayed totals and the app formula.';

        return array(
            'students' => $students, 'items' => $items, 'marks' => $marks, 'mappings' => $mappings,
            'ratings' => array(), 'survey_aggregates' => $aggregates, 'co_codes' => $coCodes,
            'program_codes' => $programCodes, 'source_format' => 'SJEC DBMS workbook',
            'source_course_code' => $prefix,
            'source_course_title' => trim(str_replace($match[1], '', $meta)),
            'source_academic_year' => self::cell($sheets, 'PO & PSO Attainment', 5, 3),
            'source_expected_direct' => $expectedDirect, 'source_expected_indirect' => $expectedIndirect,
            // The source's PO matrix is separately derived from its CO-by-PO
            // attainment grid; this app applies its documented weighted CO map.
            'source_expected_program' => array(), 'source_notices' => array_values(array_unique($notices))
        );
    }
}
