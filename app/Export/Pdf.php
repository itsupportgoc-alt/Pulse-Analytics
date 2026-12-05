<?php

declare(strict_types=1);

namespace App\Export;

/**
 * Small dependency-free PDF generator for tabular reports.
 * Uses the core Helvetica fonts so no font files are required.
 */
final class Pdf
{
    private const PAGE_W = 595.28; // A4
    private const PAGE_H = 841.89;
    private const MARGIN = 40.0;

    /** @var list<string> */
    private array $pages = [];
    private int $index = 0;
    private float $y = 0.0;

    /** @param array<string,mixed> $report */
    public static function build(array $report): string
    {
        $pdf = new self();
        $pdf->start();
        $pdf->title((string) ($report['title'] ?? 'Report'), (string) ($report['subtitle'] ?? ''));
        if (!empty($report['kpis'])) {
            $pdf->kpis($report['kpis']);
        }
        foreach (($report['sections'] ?? []) as $section) {
            $pdf->heading((string) $section['title']);
            $pdf->table($section['headers'], $section['rows'], $section['widths'] ?? []);
        }
        $pdf->footer();
        return $pdf->output();
    }

    private function start(): void
    {
        $this->pages = [''];
        $this->index = 0;
        $this->y = self::PAGE_H - 60;
    }

    private function put(string $command): void
    {
        $this->pages[$this->index] .= $command . "\n";
    }

    private function addPage(): void
    {
        $this->pages[] = '';
        $this->index++;
        $this->y = self::PAGE_H - 60;
    }

    private function ensure(float $height): void
    {
        if (($this->y - $height) < 70) {
            $this->addPage();
        }
    }

    private function encode(string $text): string
    {
        $converted = @mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
        }
        $converted = preg_replace('/[\r\n\t]+/', ' ', $converted) ?? '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
    }

    private function text(float $x, float $y, float $size, string $text, bool $bold = false, float $gray = 0.1): void
    {
        $font = $bold ? 'F2' : 'F1';
        $this->put(sprintf(
            "BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET",
            $font,
            $size,
            $gray,
            $gray,
            $gray,
            $x,
            $y,
            $this->encode($text)
        ));
    }

    private function rect(float $x, float $y, float $w, float $h, float $gray): void
    {
        $this->put(sprintf('%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f', $gray, $gray, $gray, $x, $y, $w, $h));
    }

    private function borderLine(float $x1, float $y1, float $x2, float $y2, float $gray = 0.88): void
    {
        $this->put(sprintf('%.3F %.3F %.3F RG 0.6 w %.2F %.2F m %.2F %.2F l S', $gray, $gray, $gray, $x1, $y1, $x2, $y2));
    }

    private function truncate(string $text, float $width, float $size): string
    {
        $maxChars = max(3, (int) floor($width / ($size * 0.52)));
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }
        return mb_substr($text, 0, $maxChars - 1) . '…';
    }

    private function title(string $title, string $subtitle): void
    {
        $this->text(self::MARGIN, $this->y, 20, $title, true, 0.06);
        $this->y -= 18;
        if ($subtitle !== '') {
            $this->text(self::MARGIN, $this->y, 10, $subtitle, false, 0.4);
            $this->y -= 8;
        }
        $this->text(self::MARGIN, $this->y, 8, 'Generated ' . now() . ' · Pulse Analytics', false, 0.55);
        $this->y -= 14;
        $this->borderLine(self::MARGIN, $this->y, self::PAGE_W - self::MARGIN, $this->y);
        $this->y -= 16;
    }

    /** @param list<array{label:string,value:mixed}> $kpis */
    private function kpis(array $kpis): void
    {
        $gap = 8.0;
        $perRow = 4;
        $width = (self::PAGE_W - 2 * self::MARGIN - $gap * ($perRow - 1)) / $perRow;
        $height = 40.0;
        $col = 0;
        foreach ($kpis as $kpi) {
            if ($col === 0) {
                $this->ensure($height + 10);
                $rowTop = $this->y;
            }
            $x = self::MARGIN + $col * ($width + $gap);
            $this->rect($x, $rowTop - $height, $width, $height, 0.965);
            $this->text($x + 8, $rowTop - 14, 7.5, mb_strtoupper((string) $kpi['label']), false, 0.45);
            $this->text($x + 8, $rowTop - 31, 13, (string) $kpi['value'], true, 0.1);
            $col++;
            if ($col === $perRow) {
                $col = 0;
                $this->y = $rowTop - $height - 10;
            }
        }
        if ($col !== 0) {
            $this->y = $rowTop - $height - 10;
        }
        $this->y -= 4;
    }

    private function heading(string $title): void
    {
        $this->ensure(38);
        $this->y -= 6;
        $this->text(self::MARGIN, $this->y, 11.5, $title, true, 0.12);
        $this->y -= 7;
        $this->borderLine(self::MARGIN, $this->y, self::PAGE_W - self::MARGIN, $this->y, 0.8);
        $this->y -= 4;
    }

    /** @param list<string> $headers @param list<array<int,mixed>> $rows @param list<float> $widths */
    private function table(array $headers, array $rows, array $widths): void
    {
        $contentWidth = self::PAGE_W - 2 * self::MARGIN;
        $count = max(1, count($headers));
        if (count($widths) !== $count || array_sum($widths) <= 0) {
            $widths = array_fill(0, $count, $contentWidth / $count);
        }
        $headerHeight = 17.0;
        $rowHeight = 15.0;

        $drawHeader = function () use ($headers, $widths, $headerHeight, $rowHeight, $contentWidth): void {
            $this->ensure($headerHeight + $rowHeight);
            $top = $this->y;
            $this->rect(self::MARGIN, $top - $headerHeight, $contentWidth, $headerHeight, 0.94);
            $x = self::MARGIN;
            foreach ($headers as $i => $header) {
                $this->text($x + 4, $top - 11.5, 7.5, mb_strtoupper((string) $header), true, 0.35);
                $x += $widths[$i];
            }
            $this->y = $top - $headerHeight;
        };

        $drawHeader();
        $rowIndex = 0;
        foreach ($rows as $row) {
            if (($this->y - $rowHeight) < 55) {
                $this->addPage();
                $drawHeader();
            }
            $top = $this->y;
            if ($rowIndex % 2 === 1) {
                $this->rect(self::MARGIN, $top - $rowHeight, $contentWidth, $rowHeight, 0.973);
            }
            $x = self::MARGIN;
            foreach (array_values($row) as $i => $value) {
                if ($i >= $count) {
                    break;
                }
                $text = is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value;
                $this->text($x + 4, $top - 10.5, 8, $this->truncate($text, $widths[$i] - 8, 8), false, 0.18);
                $x += $widths[$i];
            }
            $this->y = $top - $rowHeight;
            $this->borderLine(self::MARGIN, $this->y, self::PAGE_W - self::MARGIN, $this->y, 0.93);
            $rowIndex++;
        }
        if (!$rows) {
            $this->text(self::MARGIN + 4, $this->y - 12, 8, 'No data for this range.', false, 0.5);
            $this->y -= 18;
        }
        $this->y -= 6;
    }

    private function footer(): void
    {
        $total = count($this->pages);
        foreach ($this->pages as $i => $content) {
            $label = 'Page ' . ($i + 1) . ' of ' . $total . ' · Pulse Analytics';
            $this->index = $i;
            $this->text(self::PAGE_W - self::MARGIN - 130, 30, 7.5, $label, false, 0.55);
        }
    }

    private function output(): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $number = 5;
        foreach ($this->pages as $content) {
            $pageObj = $number++;
            $contentObj = $number++;
            $kids[] = $pageObj . ' 0 R';
            $objects[$pageObj] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::PAGE_W . ' ' . self::PAGE_H . '] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . $contentObj . ' 0 R >>';
            $objects[$contentObj] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $max = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 " . $max . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $max; $i++) {
            $pdf .= isset($offsets[$i]) ? sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
        }
        $pdf .= "trailer\n<< /Size " . $max . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";
        return $pdf;
    }
}
