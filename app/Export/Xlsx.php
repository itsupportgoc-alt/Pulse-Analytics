<?php

declare(strict_types=1);

namespace App\Export;

use ZipArchive;

/**
 * Minimal dependency-free XLSX writer (single worksheet, inline strings).
 */
final class Xlsx
{
    /** @param array<string,mixed> $report */
    public static function build(array $report): string
    {
        $rows = [];
        $rows[] = [(string) ($report['title'] ?? 'Report')];
        $rows[] = [(string) ($report['subtitle'] ?? '')];
        $rows[] = [];

        if (!empty($report['kpis'])) {
            $rows[] = ['Metric', 'Value'];
            foreach ($report['kpis'] as $kpi) {
                $rows[] = [(string) $kpi['label'], $kpi['value']];
            }
            $rows[] = [];
        }

        foreach (($report['sections'] ?? []) as $section) {
            $rows[] = [(string) $section['title']];
            $rows[] = $section['headers'];
            foreach ($section['rows'] as $row) {
                $rows[] = array_values($row);
            }
            $rows[] = [];
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        $rowNumber = 1;
        foreach ($rows as $row) {
            $sheet .= '<row r="' . $rowNumber . '">';
            $column = 1;
            foreach ($row as $value) {
                $ref = self::columnLetter($column) . $rowNumber;
                if (is_int($value) || is_float($value)) {
                    $sheet .= '<c r="' . $ref . '"><v>' . $value . '</v></c>';
                } elseif ($value !== null && $value !== '') {
                    $text = self::xml((string) $value);
                    $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $text . '</t></is></c>';
                }
                $column++;
            }
            $sheet .= '</row>';
            $rowNumber++;
        }
        $sheet .= '</sheetData></worksheet>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>';

        $path = tempnam(sys_get_temp_dir(), 'pulse');
        if ($path === false) {
            throw new \RuntimeException('Unable to create temporary file for XLSX export');
        }
        @unlink($path);
        $file = $path . '.xlsx';

        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Unable to create XLSX archive');
        }
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        $data = (string) file_get_contents($file);
        @unlink($file);
        return $data;
    }

    private static function columnLetter(int $number): string
    {
        $letters = '';
        while ($number > 0) {
            $mod = ($number - 1) % 26;
            $letters = chr(65 + $mod) . $letters;
            $number = intdiv($number - 1, 26);
        }
        return $letters;
    }

    private static function xml(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';
        $value = mb_substr($value, 0, 32000);
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
