<?php

/** Minimal, dependency-free reader/writer for the assessment workbook format. */
final class AssessmentXlsxWorkbook
{
    const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const PKG_REL_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public static function read($path, $rejectFormulas = true)
    {
        if (!class_exists('ZipArchive') || !class_exists('DOMDocument')) {
            throw new RuntimeException('This server needs PHP ZipArchive and DOM extensions to read Excel files.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('The uploaded file is not a readable XLSX workbook.');
        if ($zip->numFiles > 100) { $zip->close(); throw new RuntimeException('The workbook contains too many internal files.'); }
        $uncompressedBytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            $uncompressedBytes += isset($entry['size']) ? (int)$entry['size'] : 0;
            if ($uncompressedBytes > 100 * 1024 * 1024) { $zip->close(); throw new RuntimeException('The uncompressed workbook is too large.'); }
        }
        try {
            $workbook = self::loadXml($zip, 'xl/workbook.xml');
            $relationships = self::loadXml($zip, 'xl/_rels/workbook.xml.rels');
            $relationshipTargets = array();
            foreach ($relationships->getElementsByTagNameNS(self::PKG_REL_NS, 'Relationship') as $relation) {
                $relationshipTargets[$relation->getAttribute('Id')] = $relation->getAttribute('Target');
            }
            $sharedStrings = array();
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($sharedXml !== false) {
                $sharedDocument = self::parseXml($sharedXml);
                foreach ($sharedDocument->getElementsByTagNameNS(self::MAIN_NS, 'si') as $item) {
                    $text = '';
                    foreach ($item->getElementsByTagNameNS(self::MAIN_NS, 't') as $part) $text .= $part->textContent;
                    $sharedStrings[] = $text;
                }
            }
            $sheets = array();
            $sheetNodes = $workbook->getElementsByTagNameNS(self::MAIN_NS, 'sheet');
            foreach ($sheetNodes as $sheetNode) {
                $name = $sheetNode->getAttribute('name');
                $relationId = $sheetNode->getAttributeNS(self::REL_NS, 'id');
                if (!isset($relationshipTargets[$relationId])) throw new RuntimeException('The workbook has an invalid sheet reference.');
                $target = $relationshipTargets[$relationId];
                $member = isset($target[0]) && $target[0] === '/' ? ltrim($target, '/') : 'xl/' . ltrim($target, '/');
                $sheetDocument = self::loadXml($zip, $member);
                if ($rejectFormulas) {
                    foreach ($sheetDocument->getElementsByTagNameNS(self::MAIN_NS, 'f') as $formula) {
                        throw new RuntimeException('The input template contains a formula. Paste calculated values into the template, then upload it again.');
                    }
                }
                $rows = array();
                foreach ($sheetDocument->getElementsByTagNameNS(self::MAIN_NS, 'row') as $rowNode) {
                    $rowNumber = (int)$rowNode->getAttribute('r');
                    $row = array();
                    foreach ($rowNode->getElementsByTagNameNS(self::MAIN_NS, 'c') as $cell) {
                        $reference = $cell->getAttribute('r');
                        $column = self::columnIndex($reference);
                        $type = $cell->getAttribute('t');
                        $value = '';
                        if ($type === 'inlineStr') {
                            foreach ($cell->getElementsByTagNameNS(self::MAIN_NS, 't') as $part) $value .= $part->textContent;
                        } else {
                            $valueNode = $cell->getElementsByTagNameNS(self::MAIN_NS, 'v')->item(0);
                            if ($valueNode) {
                                $value = $valueNode->textContent;
                                if ($type === 's') {
                                    $index = (int)$value;
                                    if (!array_key_exists($index, $sharedStrings)) throw new RuntimeException('The workbook contains an invalid shared text reference.');
                                    $value = $sharedStrings[$index];
                                }
                            }
                        }
                        $row[$column] = trim((string)$value);
                    }
                    if ($row) {
                        ksort($row);
                        $rows[$rowNumber] = $row;
                    }
                }
                $sheets[$name] = $rows;
            }
            return $sheets;
        } finally {
            $zip->close();
        }
    }

    public static function writeToFile(array $sheets, $path)
    {
        if (!class_exists('ZipArchive') || !class_exists('XMLWriter')) throw new RuntimeException('This server needs PHP ZipArchive and XMLWriter extensions to create Excel files.');
        if (!$sheets) throw new InvalidArgumentException('At least one worksheet is required.');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Could not create the Excel file.');
        $sheetNames = array_keys($sheets);
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $workbook = new XMLWriter(); $workbook->openMemory(); $workbook->startDocument('1.0', 'UTF-8');
        $workbook->startElementNS(null, 'workbook', self::MAIN_NS); $workbook->writeAttribute('xmlns:r', self::REL_NS); $workbook->startElement('sheets');
        $relations = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($sheetNames as $index => $sheetName) {
            $id = $index + 1;
            $contentTypes .= '<Override PartName="/xl/worksheets/sheet' . $id . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $workbook->startElement('sheet'); $workbook->writeAttribute('name', self::safeSheetName($sheetName)); $workbook->writeAttribute('sheetId', (string)$id); $workbook->writeAttributeNS('r', 'id', self::REL_NS, 'rId' . $id); $workbook->endElement();
            $relations .= '<Relationship Id="rId' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $id . '.xml"/>';
            $zip->addFromString('xl/worksheets/sheet' . $id . '.xml', self::worksheetXml($sheets[$sheetName]));
        }
        $relations .= '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $workbook->endElement(); $workbook->endElement(); $workbook->endDocument();
        $contentTypes .= '</Types>';
        $relations .= '</Relationships>';
        $rootRelations = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRelations);
        $zip->addFromString('xl/workbook.xml', $workbook->outputMemory());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $relations);
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->close();
    }

    private static function worksheetXml(array $rows)
    {
        $writer = new XMLWriter(); $writer->openMemory(); $writer->startDocument('1.0', 'UTF-8');
        $writer->startElementNS(null, 'worksheet', self::MAIN_NS);
        $writer->startElement('sheetViews'); $writer->startElement('sheetView'); $writer->writeAttribute('workbookViewId', '0');
        $writer->startElement('pane'); $writer->writeAttribute('ySplit', '1'); $writer->writeAttribute('topLeftCell', 'A2'); $writer->writeAttribute('activePane', 'bottomLeft'); $writer->writeAttribute('state', 'frozen'); $writer->endElement();
        $writer->endElement(); $writer->endElement();
        $columnWidths = array();
        foreach ($rows as $row) foreach (array_values($row) as $index => $value) {
            $length = strlen((string)$value);
            $columnWidths[$index + 1] = min(48, max(isset($columnWidths[$index + 1]) ? $columnWidths[$index + 1] : 10, $length + 2));
        }
        if ($columnWidths) {
            $writer->startElement('cols');
            foreach ($columnWidths as $column => $width) { $writer->startElement('col'); $writer->writeAttribute('min', (string)$column); $writer->writeAttribute('max', (string)$column); $writer->writeAttribute('width', (string)$width); $writer->writeAttribute('customWidth', '1'); $writer->endElement(); }
            $writer->endElement();
        }
        $writer->startElement('sheetFormatPr'); $writer->writeAttribute('defaultRowHeight', '19'); $writer->endElement();
        $writer->startElement('sheetData');
        $rowIndex = 0;
        foreach ($rows as $row) {
            $rowIndex++;
            $rowHeight = 19;
            foreach (array_values($row) as $column => $value) {
                if (is_int($value) || is_float($value)) continue;
                $width = isset($columnWidths[$column + 1]) ? $columnWidths[$column + 1] : 12;
                $rowHeight = max($rowHeight, min(240, (int)ceil(max(1, strlen((string)$value)) / max(8, $width)) * 16));
            }
            $writer->startElement('row'); $writer->writeAttribute('r', (string)$rowIndex); $writer->writeAttribute('ht', (string)$rowHeight); $writer->writeAttribute('customHeight', '1');
            $columnIndex = 0;
            foreach (array_values($row) as $value) {
                $columnIndex++; $reference = self::columnName($columnIndex) . $rowIndex;
                $writer->startElement('c'); $writer->writeAttribute('r', $reference);
                if ($rowIndex === 1) $writer->writeAttribute('s', '1');
                if (is_int($value) || is_float($value)) {
                    $writer->startElement('v'); $writer->text((string)$value); $writer->endElement();
                } else {
                    if ($rowIndex !== 1) $writer->writeAttribute('s', '2');
                    $writer->writeAttribute('t', 'inlineStr'); $writer->startElement('is'); $writer->startElement('t');
                    if ((string)$value !== trim((string)$value)) $writer->writeAttribute('xml:space', 'preserve');
                    $writer->text((string)$value); $writer->endElement(); $writer->endElement();
                }
                $writer->endElement();
            }
            $writer->endElement();
        }
        $writer->endElement(); $writer->endElement(); $writer->endDocument();
        return $writer->outputMemory();
    }

    private static function stylesXml()
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Aptos"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Aptos"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF176B4B"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFD6E2DA"/></left><right style="thin"><color rgb="FFD6E2DA"/></right><top style="thin"><color rgb="FFD6E2DA"/></top><bottom style="thin"><color rgb="FFD6E2DA"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function loadXml(ZipArchive $zip, $member)
    {
        $content = $zip->getFromName($member);
        if ($content === false) throw new RuntimeException('The workbook is missing a required internal part.');
        return self::parseXml($content);
    }

    private static function parseXml($content)
    {
        $document = new DOMDocument();
        if (!$document->loadXML($content, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOERROR | LIBXML_NOWARNING)) throw new RuntimeException('The workbook contains invalid XML.');
        return $document;
    }

    private static function columnIndex($reference)
    {
        preg_match('/^[A-Z]+/', strtoupper($reference), $match);
        if (!$match) throw new RuntimeException('The workbook contains an invalid cell reference.');
        $index = 0;
        foreach (str_split($match[0]) as $letter) $index = $index * 26 + ord($letter) - 64;
        return $index;
    }

    public static function columnName($index)
    {
        $name = '';
        while ($index > 0) { $index--; $name = chr(65 + ($index % 26)) . $name; $index = (int)($index / 26); }
        return $name;
    }

    private static function safeSheetName($name)
    {
        $name = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', (string)$name);
        return substr($name, 0, 31) ?: 'Sheet';
    }
}
