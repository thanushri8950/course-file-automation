<?php

/** Small built-in PDF writer for the attainment summary (no external binary needed). */
final class AssessmentSimplePdf
{
    public static function render(array $lines)
    {
        $wrapped = array();
        foreach ($lines as $line) {
            $line = (string)$line;
            if (function_exists('iconv')) $line = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $line);
            $line = preg_replace('/[^\x20-\x7E]/', '', $line);
            foreach (explode("\n", wordwrap($line, 94, "\n", true)) as $part) $wrapped[] = $part;
        }
        $pages = array_chunk($wrapped, 48);
        if (!$pages) $pages = array(array('No results are available.'));
        $objects = array();
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $pageReferences = array();
        foreach ($pages as $index => $pageLines) {
            $pageObject = 4 + $index * 2; $streamObject = $pageObject + 1;
            $pageReferences[] = $pageObject . ' 0 R';
            $stream = "BT\n/F1 10 Tf\n";
            $y = 800;
            foreach ($pageLines as $lineIndex => $line) {
                if ($index === 0 && $lineIndex === 0) $stream .= "/F1 16 Tf\n";
                elseif ($index === 0 && $lineIndex === 1) $stream .= "/F1 11 Tf\n";
                $stream .= '1 0 0 1 42 ' . $y . " Tm\n(" . self::escape($line) . ") Tj\n";
                $y -= ($index === 0 && $lineIndex === 0) ? 26 : 15;
                if ($index === 0 && $lineIndex === 0) $stream .= "/F1 10 Tf\n";
            }
            $stream .= "ET\n";
            $objects[$pageObject] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $streamObject . ' 0 R >>';
            $objects[$streamObject] = '<< /Length ' . strlen($stream) . ">>\nstream\n" . $stream . "endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageReferences) . '] /Count ' . count($pageReferences) . ' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n%SJEC\n"; $offsets = array(0);
        $maxObject = max(array_keys($objects));
        for ($id = 1; $id <= $maxObject; $id++) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $objects[$id] . "\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . ($maxObject + 1) . "\n0000000000 65535 f \n";
        for ($id = 1; $id <= $maxObject; $id++) $pdf .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
        $pdf .= "trailer\n<< /Size " . ($maxObject + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF\n";
        return $pdf;
    }

    private static function escape($value)
    {
        return str_replace(array('\\', '(', ')'), array('\\\\', '\\(', '\\)'), (string)$value);
    }
}
