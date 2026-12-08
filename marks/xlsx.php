<?php
/**
 * Minimal .xlsx writer (no libraries; needs PHP's zip extension).
 * $sheets: array of sheet name => array of rows; each row is an array of strings/numbers.
 * Returns the path of a temporary .xlsx file; the caller deletes it.
 */
function xlsx_col($index)
{
    $name = '';
    for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
        $name = chr(65 + ($n - 1) % 26) . $name;
    }
    return $name;
}

function xlsx_text($value)
{
    // strip characters that are illegal in XML 1.0
    $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string)$value);
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function xlsx_build(array $sheets)
{
    $path = tempnam(sys_get_temp_dir(), 'marks');
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not create the Excel file.');
    }

    $names = array();
    $sheetXml = array();
    foreach ($sheets as $title => $rows) {
        $clean = trim(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $title));
        $clean = mb_substr($clean === '' ? 'Sheet' : $clean, 0, 28);
        $unique = $clean;
        for ($i = 2; in_array(mb_strtolower($unique), $names, true); $i++) {
            $unique = mb_substr($clean, 0, 25) . ' ' . $i;
        }
        $names[] = mb_strtolower($unique);
        $titles[] = $unique;

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach (array_values($rows) as $r => $row) {
            $xml .= '<row r="' . ($r + 1) . '">';
            foreach (array_values($row) as $c => $cell) {
                $ref = xlsx_col($c) . ($r + 1);
                if ($cell === null || $cell === '') {
                    continue;
                }
                if (is_int($cell) || is_float($cell)) {
                    $xml .= '<c r="' . $ref . '"><v>' . $cell . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . xlsx_text($cell) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $sheetXml[] = $xml . '</sheetData></worksheet>';
    }
    if (!$sheetXml) {
        $titles = array('Sheet1');
        $sheetXml[] = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData/></worksheet>';
    }

    $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
    $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    foreach ($sheetXml as $i => $xml) {
        $n = $i + 1;
        $zip->addFromString("xl/worksheets/sheet$n.xml", $xml);
        $types .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wb .= '<sheet name="' . xlsx_text($titles[$i]) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
    }
    $zip->addFromString('[Content_Types].xml', $types . '</Types>');
    $zip->addFromString('xl/workbook.xml', $wb . '</sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', $rels . '</Relationships>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->close();
    return $path;
}
