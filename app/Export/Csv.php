<?php

declare(strict_types=1);

namespace App\Export;

final class Csv
{
    /** @param array<string,mixed> $report */
    public static function build(array $report): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Unable to create CSV buffer');
        }
        fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel detects the encoding
        fputcsv($handle, [(string) ($report['title'] ?? 'Report')]);
        fputcsv($handle, [(string) ($report['subtitle'] ?? '')]);
        fputcsv($handle, []);

        if (!empty($report['kpis'])) {
            fputcsv($handle, ['Metric', 'Value']);
            foreach ($report['kpis'] as $kpi) {
                fputcsv($handle, [$kpi['label'], $kpi['value']]);
            }
            fputcsv($handle, []);
        }

        foreach (($report['sections'] ?? []) as $section) {
            fputcsv($handle, [(string) $section['title']]);
            fputcsv($handle, $section['headers']);
            foreach ($section['rows'] as $row) {
                fputcsv($handle, array_map(static fn ($v) => is_bool($v) ? ($v ? 'yes' : 'no') : $v, $row));
            }
            fputcsv($handle, []);
        }

        rewind($handle);
        $contents = (string) stream_get_contents($handle);
        fclose($handle);
        return $contents;
    }
}
