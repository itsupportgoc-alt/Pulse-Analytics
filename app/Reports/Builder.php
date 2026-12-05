<?php

declare(strict_types=1);

namespace App\Reports;

use App\Analytics\DateRange;
use App\Analytics\Geo;
use App\Analytics\Stats;
use App\Core\Database;

/**
 * Builds a renderer-agnostic report payload (KPIs + sections) for CSV/XLSX/PDF.
 */
final class Builder
{
    public const TYPES = [
        'summary' => 'Summary & website comparison',
        'pages'   => 'Page analytics',
        'traffic' => 'Traffic sources',
        'sessions'=> 'Session log',
        'monthly' => 'Monthly & yearly traffic',
    ];

    /** @param list<int>|null $siteIds */
    public static function build(string $type, ?array $siteIds, DateRange $range): array
    {
        $kpis = Stats::kpis($siteIds, $range);
        $report = [
            'title'    => self::TYPES[$type] ?? 'Analytics report',
            'subtitle' => (self::scopeLabel($siteIds)) . ' · ' . $range->label,
            'kpis'     => [
                ['label' => 'Sessions', 'value' => number_format($kpis['sessions'])],
                ['label' => 'Unique visitors', 'value' => number_format($kpis['unique_visitors'])],
                ['label' => 'Page views', 'value' => number_format($kpis['page_views'])],
                ['label' => 'Bounce rate', 'value' => number_format($kpis['bounce_rate'], 1) . '%'],
                ['label' => 'Avg. duration', 'value' => format_duration($kpis['avg_duration'])],
                ['label' => 'Pages / session', 'value' => number_format($kpis['pages_per_session'], 2)],
                ['label' => 'New visitors', 'value' => number_format($kpis['new_visitors'])],
                ['label' => 'Conversions', 'value' => number_format($kpis['conversions'])],
            ],
            'sections' => [],
        ];

        switch ($type) {
            case 'pages':
                $pages = Stats::pages($siteIds, $range, 500, 0, false, false);
                $report['sections'][] = [
                    'title'   => 'Pages',
                    'headers' => ['Page', 'Title', 'Views', 'Visitors', 'Avg. duration (s)', 'Scroll %', 'Exits'],
                    'widths'  => [150, 150, 40, 50, 55, 40, 35],
                    'rows'    => array_map(static fn ($p) => [
                        $p['path'],
                        (string) ($p['title'] ?? ''),
                        (int) $p['views'],
                        (int) $p['visitors'],
                        (int) round((float) $p['avg_duration']),
                        $p['avg_scroll'] !== null ? (int) round((float) $p['avg_scroll']) : '',
                        (int) $p['exits'],
                    ], $pages),
                ];
                $report['sections'][] = [
                    'title'   => 'Landing pages',
                    'headers' => ['Page', 'Sessions', 'Bounces'],
                    'widths'  => [280, 120, 110],
                    'rows'    => array_map(static fn ($p) => [$p['path'], (int) $p['sessions'], (int) $p['bounces']], Stats::entryPages($siteIds, $range, 50)),
                ];
                $report['sections'][] = [
                    'title'   => 'Exit pages',
                    'headers' => ['Page', 'Exits'],
                    'widths'  => [320, 140],
                    'rows'    => array_map(static fn ($p) => [$p['path'], (int) $p['exits']], Stats::exitPages($siteIds, $range, 50)),
                ];
                break;

            case 'traffic':
                $report['sections'][] = [
                    'title'   => 'Traffic sources',
                    'headers' => ['Source', 'Sessions', 'Visitors'],
                    'widths'  => [240, 140, 130],
                    'rows'    => array_map(static fn ($r) => [ucfirst((string) $r['label']), (int) $r['total'], (int) $r['visitors']], Stats::breakdown($siteIds, $range, 'source', 20)),
                ];
                $report['sections'][] = [
                    'title'   => 'Referral websites',
                    'headers' => ['Referrer', 'Sessions', 'Visitors'],
                    'widths'  => [300, 100, 110],
                    'rows'    => array_map(static fn ($r) => [$r['host'], (int) $r['sessions'], (int) $r['visitors']], Stats::referrers($siteIds, $range, 30)),
                ];
                $report['sections'][] = [
                    'title'   => 'Search engines',
                    'headers' => ['Search engine', 'Sessions'],
                    'widths'  => [350, 160],
                    'rows'    => array_map(static fn ($r) => [$r['host'], (int) $r['sessions']], Stats::searchEngines($siteIds, $range, 20)),
                ];
                $report['sections'][] = [
                    'title'   => 'Campaigns',
                    'headers' => ['Campaign', 'Source', 'Medium', 'Sessions', 'Visitors'],
                    'widths'  => [190, 110, 100, 60, 60],
                    'rows'    => array_map(static fn ($r) => [$r['campaign'], $r['source'], $r['medium'], (int) $r['sessions'], (int) $r['visitors']], Stats::campaigns($siteIds, $range, 30)),
                ];
                $report['sections'][] = [
                    'title'   => 'Countries',
                    'headers' => ['Country', 'Sessions', 'Visitors'],
                    'widths'  => [300, 100, 110],
                    'rows'    => array_map(static fn ($r) => [
                        Geo::countryName($r['label'] === 'Unknown' ? null : $r['label']),
                        (int) $r['total'],
                        (int) $r['visitors'],
                    ], Stats::breakdown($siteIds, $range, 'country', 30)),
                ];
                break;

            case 'sessions':
                $report['sections'][] = [
                    'title'   => 'Sessions',
                    'headers' => ['Started', 'Website', 'Landing page', 'Source', 'Device', 'Browser', 'Country', 'Pages', 'Duration', 'Visitor'],
                    'widths'  => [85, 70, 130, 55, 45, 50, 40, 32, 38, 45],
                    'rows'    => self::sessionRows($siteIds, $range),
                ];
                $report['sections'][] = [
                    'title'   => 'Devices',
                    'headers' => ['Device', 'Sessions'],
                    'widths'  => [300, 160],
                    'rows'    => array_map(static fn ($r) => [ucfirst((string) $r['label']), (int) $r['total']], Stats::breakdown($siteIds, $range, 'device_type', 10)),
                ];
                $report['sections'][] = [
                    'title'   => 'Browsers',
                    'headers' => ['Browser', 'Sessions'],
                    'widths'  => [300, 160],
                    'rows'    => array_map(static fn ($r) => [(string) $r['label'], (int) $r['total']], Stats::breakdown($siteIds, $range, 'browser', 15)),
                ];
                break;

            case 'monthly':
                $year = (int) date('Y', strtotime($range->endDate));
                $report['sections'][] = [
                    'title'   => 'Monthly traffic — ' . $year,
                    'headers' => ['Month', 'Sessions', 'Visitors', 'Page views', 'Bounce rate', 'Avg. duration'],
                    'widths'  => [120, 80, 80, 85, 70, 80],
                    'rows'    => array_map(static fn ($m) => [
                        $m['month'],
                        (int) $m['sessions'],
                        (int) $m['visitors'],
                        (int) $m['page_views'],
                        number_format((float) $m['bounce_rate'], 1) . '%',
                        format_duration((int) $m['avg_duration']),
                    ], Stats::monthlyTraffic($siteIds, $year)),
                ];
                $report['sections'][] = [
                    'title'   => 'Yearly traffic',
                    'headers' => ['Year', 'Sessions', 'Visitors', 'Page views'],
                    'widths'  => [120, 100, 100, 100],
                    'rows'    => array_map(static fn ($y) => [(int) $y['year'], (int) $y['sessions'], (int) $y['visitors'], (int) $y['page_views']], Stats::yearlyTraffic($siteIds)),
                ];
                break;

            case 'summary':
            default:
                $comparison = Stats::comparison($siteIds, $range);
                $report['sections'][] = [
                    'title'   => 'Website comparison',
                    'headers' => ['Website', 'Sessions', 'Visitors', 'Page views', 'Bounce rate', 'Avg. duration', 'Sessions change %'],
                    'widths'  => [120, 55, 55, 65, 55, 70, 60],
                    'rows'    => array_map(static fn ($r) => [
                        $r['name'],
                        (int) $r['sessions'],
                        (int) $r['uniques'],
                        (int) $r['page_views'],
                        number_format((float) $r['bounce_rate'], 1) . '%',
                        format_duration((int) $r['avg_duration']),
                        $r['change_sessions'] !== null ? ($r['change_sessions'] > 0 ? '+' : '') . number_format((float) $r['change_sessions'], 1) . '%' : '—',
                    ], $comparison),
                ];
                $report['sections'][] = [
                    'title'   => 'Top pages',
                    'headers' => ['Page', 'Views', 'Visitors', 'Avg. duration', 'Exits'],
                    'widths'  => [210, 60, 65, 80, 50],
                    'rows'    => array_map(static fn ($p) => [
                        $p['path'],
                        (int) $p['views'],
                        (int) $p['visitors'],
                        format_duration((int) round((float) $p['avg_duration'])),
                        (int) $p['exits'],
                    ], Stats::pages($siteIds, $range, 20)),
                ];
                $report['sections'][] = [
                    'title'   => 'Traffic sources',
                    'headers' => ['Source', 'Sessions', 'Visitors'],
                    'widths'  => [240, 120, 120],
                    'rows'    => array_map(static fn ($r) => [ucfirst((string) $r['label']), (int) $r['total'], (int) $r['visitors']], Stats::breakdown($siteIds, $range, 'source', 10)),
                ];
                break;
        }

        foreach ($report['sections'] as &$section) {
            if (!empty($section['rows'])) {
                continue;
            }
            $section['rows'] = [];
        }
        unset($section);

        return $report;
    }

    /** @param list<int>|null $siteIds */
    private static function scopeLabel(?array $siteIds): string
    {
        if ($siteIds === null) {
            return 'All websites';
        }
        if (!$siteIds) {
            return 'No websites';
        }
        $names = Database::all(
            'SELECT name FROM websites WHERE id IN (' . implode(',', array_map('intval', $siteIds)) . ') ORDER BY name'
        );
        return implode(', ', array_column($names, 'name'));
    }

    /** @param list<int>|null $siteIds */
    private static function sessionRows(?array $siteIds, DateRange $range, int $limit = 2000): array
    {
        $where = 's.started_at >= ? AND s.started_at < ?';
        $params = [$range->start(), $range->endExclusive()];
        if ($siteIds !== null) {
            if (!$siteIds) {
                return [];
            }
            $where .= ' AND s.website_id IN (' . implode(',', array_map('intval', $siteIds)) . ')';
        }
        $rows = Database::all(
            "SELECT s.*, w.name AS website_name FROM sessions s JOIN websites w ON w.id = s.website_id
             WHERE $where ORDER BY s.started_at DESC LIMIT " . max(1, min(5000, $limit)),
            $params
        );
        return array_map(static fn ($r) => [
            format_datetime($r['started_at'], 'Y-m-d H:i'),
            $r['website_name'],
            $r['entry_path'] ?: '/',
            ucfirst((string) $r['source']),
            $r['device_type'],
            (string) ($r['browser'] ?? ''),
            (string) ($r['country'] ?? ''),
            (int) $r['page_views'],
            format_duration((int) $r['duration']),
            (int) $r['is_new_visitor'] ? 'New' : 'Returning',
        ], $rows);
    }
}
