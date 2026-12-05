<?php
require_once __DIR__ . '/XlsxWorkbook.php';

final class AssessmentInputWorkbook
{
    private static function text($value) { return trim((string)$value); }

    private static function headerMap(array $row, $sheetName)
    {
        $map = array();
        foreach ($row as $index => $label) {
            $key = strtolower(preg_replace('/[^a-z0-9]/i', '', trim((string)$label)));
            if ($key !== '') $map[$key] = $index;
        }
        if (!$map) throw new RuntimeException($sheetName . ' sheet needs a header row.');
        return $map;
    }

    private static function value(array $row, array $headers, $name, $sheetName, $required = true)
    {
        $key = strtolower(preg_replace('/[^a-z0-9]/i', '', $name));
        if (!isset($headers[$key])) {
            if ($required) throw new RuntimeException($sheetName . ' sheet is missing the "' . $name . '" column.');
            return '';
        }
        return isset($row[$headers[$key]]) ? self::text($row[$headers[$key]]) : '';
    }

    private static function dataRows(array $rows, $sheetName)
    {
        if (!$rows) throw new RuntimeException($sheetName . ' sheet is empty.');
        $header = reset($rows);
        $headers = self::headerMap($header, $sheetName);
        return array($headers, array_slice($rows, 1, null, true));
    }

    public static function parse($path)
    {
        $sheets = AssessmentXlsxWorkbook::read($path);
        $requiredSheets = array('Students', 'Items', 'Marks', 'Mappings', 'Survey');
        foreach ($requiredSheets as $name) if (!isset($sheets[$name])) throw new RuntimeException('This is not the SJEC assessment input template. Download the template and use its Students, Items, Marks, Mappings, and Survey sheets.');
        $data = array('students' => array(), 'items' => array(), 'marks' => array(), 'mappings' => array(), 'ratings' => array());
        $studentNames = array();
        list($headers, $rows) = self::dataRows($sheets['Students'], 'Students');
        foreach ($rows as $row) {
            $usn = strtoupper(self::value($row, $headers, 'USN', 'Students'));
            $name = self::value($row, $headers, 'Name', 'Students');
            if ($usn === '' && $name === '') continue;
            if ($usn === '' || $name === '') throw new RuntimeException('Each Students row needs both a USN and a Name.');
            if (strlen($usn) > 80 || strlen($name) > 255) throw new RuntimeException('A student USN or name is too long.');
            if (isset($studentNames[$usn])) throw new RuntimeException('Duplicate student USN: ' . $usn . '.');
            $studentNames[$usn] = $name;
        }
        if (!$studentNames || count($studentNames) > 5000) throw new RuntimeException('Add between 1 and 5,000 students to the Students sheet.');
        $data['students'] = $studentNames;

        list($headers, $rows) = self::dataRows($sheets['Items'], 'Items');
        $itemCodes = array(); $coTypes = array(); $coCodes = array();
        foreach ($rows as $row) {
            $code = strtoupper(self::value($row, $headers, 'Item Code', 'Items'));
            $type = strtoupper(self::value($row, $headers, 'Type', 'Items'));
            $category = self::value($row, $headers, 'Category', 'Items');
            $co = strtoupper(self::value($row, $headers, 'CO', 'Items'));
            $max = self::value($row, $headers, 'Max Marks', 'Items');
            if ($code === '' && $type === '' && $co === '') continue;
            if ($code === '' || $category === '' || $co === '' || !in_array($type, array('FORMATIVE', 'SUMMATIVE'), true) || !is_numeric($max) || (float)$max <= 0) throw new RuntimeException('Each Items row needs an Item Code, Type (FORMATIVE or SUMMATIVE), Category, CO, and positive Max Marks.');
            if (strlen($code) > 80 || strlen($category) > 80 || strlen($co) > 40) throw new RuntimeException('An item or outcome label is too long.');
            if (isset($itemCodes[$code])) throw new RuntimeException('Duplicate item code: ' . $code . '.');
            $itemCodes[$code] = array('code' => $code, 'type' => $type, 'category' => $category, 'co' => $co, 'max' => (float)$max);
            $coTypes[$co][$type] = true; $coCodes[$co] = true;
        }
        if (!$itemCodes || count($itemCodes) > 500) throw new RuntimeException('Add between 1 and 500 items to the Items sheet.');
        foreach ($coTypes as $co => $types) {
            if (empty($types['FORMATIVE']) || empty($types['SUMMATIVE'])) throw new RuntimeException($co . ' needs at least one FORMATIVE and one SUMMATIVE item.');
        }
        $data['items'] = $itemCodes; $data['co_codes'] = array_keys($coCodes);

        list($headers, $rows) = self::dataRows($sheets['Marks'], 'Marks');
        $markKeys = array();
        foreach ($rows as $row) {
            $usn = strtoupper(self::value($row, $headers, 'USN', 'Marks'));
            $itemCode = strtoupper(self::value($row, $headers, 'Item Code', 'Marks'));
            $mark = self::value($row, $headers, 'Marks', 'Marks');
            if ($usn === '' && $itemCode === '' && $mark === '') continue;
            if (!isset($studentNames[$usn])) throw new RuntimeException('Marks sheet contains a USN that is not listed on Students: ' . $usn . '.');
            if (!isset($itemCodes[$itemCode])) throw new RuntimeException('Marks sheet contains an unknown Item Code: ' . $itemCode . '.');
            if (!is_numeric($mark) || (float)$mark < 0 || (float)$mark > $itemCodes[$itemCode]['max']) throw new RuntimeException('Marks for ' . $itemCode . ' must be between 0 and its maximum of ' . $itemCodes[$itemCode]['max'] . '.');
            $key = $usn . '|' . $itemCode;
            if (isset($markKeys[$key])) throw new RuntimeException('Duplicate mark entry for ' . $usn . ' on ' . $itemCode . '.');
            $markKeys[$key] = array('usn' => $usn, 'item_code' => $itemCode, 'marks' => (float)$mark);
        }
        foreach ($itemCodes as $code => $item) {
            $count = 0; foreach ($markKeys as $mark) if ($mark['item_code'] === $code) $count++;
            if ($count === 0) throw new RuntimeException('No student marks were supplied for item ' . $code . '.');
        }
        if (!$markKeys || count($markKeys) > 200000) throw new RuntimeException('Add between 1 and 200,000 student mark rows.');
        $data['marks'] = array_values($markKeys);

        list($headers, $rows) = self::dataRows($sheets['Mappings'], 'Mappings');
        $mappingKeys = array(); $programCodes = array();
        foreach ($rows as $row) {
            $co = strtoupper(self::value($row, $headers, 'CO', 'Mappings'));
            $target = strtoupper(self::value($row, $headers, 'Outcome', 'Mappings'));
            $weight = self::value($row, $headers, 'Weight', 'Mappings');
            if ($co === '' && $target === '' && $weight === '') continue;
            if (!isset($coCodes[$co])) throw new RuntimeException('Mappings sheet contains a CO that is not listed in Items: ' . $co . '.');
            if (!preg_match('/^(PO|PSO)[A-Z0-9._-]*$/', $target)) throw new RuntimeException('Outcome values must be PO or PSO codes, such as PO1 or PSO1.');
            if (!is_numeric($weight) || (float)$weight < 1 || (float)$weight > 3) throw new RuntimeException('Each mapping weight must be from 1 to 3, as in the workbook mapping matrix.');
            $key = $co . '|' . $target;
            if (isset($mappingKeys[$key])) throw new RuntimeException('Duplicate mapping for ' . $co . ' and ' . $target . '.');
            $mappingKeys[$key] = array('co' => $co, 'target' => $target, 'weight' => (float)$weight);
            $programCodes[$target] = (strpos($target, 'PSO') === 0) ? 'PSO' : 'PO';
        }
        if (!$mappingKeys) throw new RuntimeException('Add at least one CO-to-PO or CO-to-PSO mapping.');
        $data['mappings'] = array_values($mappingKeys); $data['program_codes'] = $programCodes;

        list($headers, $rows) = self::dataRows($sheets['Survey'], 'Survey');
        $ratingKeys = array();
        foreach ($rows as $row) {
            $usn = strtoupper(self::value($row, $headers, 'USN', 'Survey'));
            $co = strtoupper(self::value($row, $headers, 'CO', 'Survey'));
            $rating = self::value($row, $headers, 'Rating', 'Survey');
            if ($usn === '' && $co === '' && $rating === '') continue;
            if (!isset($studentNames[$usn])) throw new RuntimeException('Survey sheet contains a USN that is not listed on Students: ' . $usn . '.');
            if (!isset($coCodes[$co])) throw new RuntimeException('Survey sheet contains an unknown CO: ' . $co . '.');
            if (!is_numeric($rating) || (int)$rating < 1 || (int)$rating > 5 || (float)$rating !== (float)(int)$rating) throw new RuntimeException('Survey ratings must be whole numbers from 1 to 5.');
            $key = $usn . '|' . $co;
            if (isset($ratingKeys[$key])) throw new RuntimeException('Duplicate survey rating for ' . $usn . ' and ' . $co . '.');
            $ratingKeys[$key] = array('usn' => $usn, 'co' => $co, 'rating' => (int)$rating);
        }
        if (!$ratingKeys) throw new RuntimeException('Add at least one survey rating for indirect CO attainment.');
        $data['ratings'] = array_values($ratingKeys);
        return $data;
    }
}
