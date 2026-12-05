<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Core\Database;
use App\Core\Settings;

/**
 * All dashboard statistics. Every value is aggregated from stored tracking
 * records - nothing is mocked or hardcoded.
 */
final class Stats
{
    /** @param list<int>|null $siteIds null = all websites */
    private static function scope(?array $siteIds, string $column = 'website_id'): array
    {
        if ($siteIds === null) {
            return ['1=1', []];
        }
        if (count($siteIds) === 0) {
            return ['1=0', []];
        }
        $placeholders = implode(',', array_fill(0, count($siteIds), '?'));
        return ["$column IN ($placeholders)", array_values($siteIds)];
    }

    /** @param list<int>|null $siteIds */
    public static function kpis(?array $siteIds, DateRange $range): array
    {
        [$scope, $params] = self::scope($siteIds, 's.website_id');
        $sessions = Database::one(
            "SELECT COUNT(*) AS sessions, COUNT(DISTINCT s.visitor_id) AS uniques,
                    COALESCE(SUM(s.is_new_visitor),0) AS new_visitors,
                    COALESCE(SUM(s.is_bounce),0) AS bounces,
                    COALESCE(SUM(s.duration),0) AS duration_sum,
                    COALESCE(SUM(s.page_views),0) AS pv_in_sessions,
                    COALESCE(SUM(s.events_count),0) AS events
             FROM sessions s
             WHERE $scope AND s.started_at >= ? AND s.started_at < ?",
            array_merge($params, [$range->start(), $range->endExclusive()])
        ) ?? [];

        [$pvScope, $pvParams] = self::scope($siteIds, 'website_id');
        $pageViews = (int) Database::value(
            "SELECT COUNT(*) FROM page_views WHERE $pvScope AND created_at >= ? AND created_at < ?",
            array_merge($pvParams, [$range->start(), $range->endExclusive()])
        );

        $visitorDays = (int) Database::value(
            "SELECT COALESCE(SUM(daily),0) FROM (
                SELECT DATE(s.started_at) AS d, COUNT(DISTINCT s.visitor_id) AS daily
                FROM sessions s
                WHERE $scope AND s.started_at >= ? AND s.started_at < ?
                GROUP BY DATE(s.started_at)
             ) t",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );

        $activeWindow = max(60, Settings::int('active_window') ?: 300);
        [$activeScope, $activeParams] = self::scope($siteIds, 'website_id');
        $activeNow = (int) Database::value(
            "SELECT COUNT(*) FROM sessions WHERE $activeScope AND last_activity_at >= ?",
            array_merge($activeParams, [date('Y-m-d H:i:s', time() - $activeWindow)])
        );

        [$convScope, $convParams] = self::scope($siteIds, 'website_id');
        $conversions = (int) Database::value(
            "SELECT COUNT(*) FROM conversions WHERE $convScope AND created_at >= ? AND created_at < ?",
            array_merge($convParams, [$range->start(), $range->endExclusive()])
        );

        $sessionCount = (int) ($sessions['sessions'] ?? 0);
        $bounces = (int) ($sessions['bounces'] ?? 0);
        $durationSum = (int) ($sessions['duration_sum'] ?? 0);

        [$wScope, $wParams] = self::scope($siteIds, 'id');
        $websiteCount = (int) Database::value("SELECT COUNT(*) FROM websites WHERE $wScope", $wParams);

        return [
            'total_visitors'    => $visitorDays,
            'unique_visitors'   => (int) ($sessions['uniques'] ?? 0),
            'page_views'        => $pageViews,
            'sessions'          => $sessionCount,
            'active_now'        => $activeNow,
            'avg_duration'      => $sessionCount > 0 ? (int) round($durationSum / $sessionCount) : 0,
            'bounce_rate'       => $sessionCount > 0 ? round($bounces / $sessionCount * 100, 1) : 0.0,
            'new_visitors'      => (int) ($sessions['new_visitors'] ?? 0),
            'returning_visitors'=> max(0, $sessionCount - (int) ($sessions['new_visitors'] ?? 0)),
            'websites'          => $websiteCount,
            'pages_per_session' => $sessionCount > 0 ? round((int) ($sessions['pv_in_sessions'] ?? 0) / $sessionCount, 2) : 0.0,
            'conversions'       => $conversions,
            'conversion_rate'   => $sessionCount > 0 ? round($conversions / $sessionCount * 100, 1) : 0.0,
            'events'            => (int) ($sessions['events'] ?? 0),
            'visits_with_pv'    => (int) ($sessions['pv_in_sessions'] ?? 0),
        ];
    }

    /** Daily series, zero filled. */
    public static function timeseries(?array $siteIds, DateRange $range): array
    {
        [$scope, $params] = self::scope($siteIds, 's.website_id');
        $dateParams = array_merge($params, [$range->start(), $range->endExclusive()]);

        $sessions = Database::all(
            "SELECT DATE(s.started_at) AS d, COUNT(*) AS sessions, COUNT(DISTINCT s.visitor_id) AS visitors,
                    COALESCE(SUM(s.is_new_visitor),0) AS new_visitors, COALESCE(SUM(s.is_bounce),0) AS bounces,
                    COALESCE(SUM(s.duration),0) AS duration_sum, COALESCE(SUM(s.page_views),0) AS pv
             FROM sessions s
             WHERE $scope AND s.started_at >= ? AND s.started_at < ?
             GROUP BY DATE(s.started_at) ORDER BY d",
            $dateParams
        );

        [$pvScope, $pvParams] = self::scope($siteIds, 'website_id');
        $pageViews = Database::all(
            "SELECT DATE(created_at) AS d, COUNT(*) AS views FROM page_views
             WHERE $pvScope AND created_at >= ? AND created_at < ?
             GROUP BY DATE(created_at) ORDER BY d",
            array_merge($pvParams, [$range->start(), $range->endExclusive()])
        );

        $sessionMap = [];
        foreach ($sessions as $row) {
            $sessionMap[(string) $row['d']] = $row;
        }
        $pvMap = [];
        foreach ($pageViews as $row) {
            $pvMap[(string) $row['d']] = (int) $row['views'];
        }

        $out = [];
        foreach ($range->dates() as $date) {
            $s = $sessionMap[$date] ?? null;
            $out[] = [
                'date'         => $date,
                'label'        => date('M j', strtotime($date)),
                'visitors'     => (int) ($s['visitors'] ?? 0),
                'new_visitors' => (int) ($s['new_visitors'] ?? 0),
                'sessions'     => (int) ($s['sessions'] ?? 0),
                'page_views'   => (int) ($pvMap[$date] ?? 0),
                'bounces'      => (int) ($s['bounces'] ?? 0),
                'duration_sum' => (int) ($s['duration_sum'] ?? 0),
            ];
        }
        return $out;
    }

    /** @param list<int>|null $siteIds */
    public static function breakdown(?array $siteIds, DateRange $range, string $column, int $limit = 10): array
    {
        $allowed = ['device_type', 'browser', 'os', 'country', 'source', 'city', 'language', 'medium', 'campaign', 'referrer_host'];
        if (!in_array($column, $allowed, true)) {
            throw new \InvalidArgumentException('Unsupported breakdown column');
        }
        [$scope, $params] = self::scope($siteIds, 'website_id');
        return Database::all(
            "SELECT COALESCE(NULLIF($column, ''), 'Unknown') AS label, COUNT(*) AS total,
                    COUNT(DISTINCT visitor_id) AS visitors
             FROM sessions
             WHERE $scope AND started_at >= ? AND started_at < ?
             GROUP BY label ORDER BY total DESC LIMIT $limit",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
    }

    public static function newVsReturning(?array $siteIds, DateRange $range): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        $row = Database::one(
            "SELECT COALESCE(SUM(is_new_visitor),0) AS new_count, COUNT(*) AS total
             FROM sessions WHERE $scope AND started_at >= ? AND started_at < ?",
            array_merge($params, [$range->start(), $range->endExclusive()])
        ) ?? ['new_count' => 0, 'total' => 0];
        return [
            'new'       => (int) $row['new_count'],
            'returning' => max(0, (int) $row['total'] - (int) $row['new_count']),
        ];
    }

    /** Top pages ordered by views (or fewest views when $ascending). */
    public static function pages(?array $siteIds, DateRange $range, int $limit = 10, int $offset = 0, bool $ascending = false, bool $withCount = false, string $search = ''): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        $order = $ascending ? 'ASC' : 'DESC';
        $where = "$scope AND created_at >= ? AND created_at < ?";
        $bind = array_merge($params, [$range->start(), $range->endExclusive()]);
        if ($search !== '') {
            $where .= ' AND path LIKE ?';
            $bind[] = '%' . $search . '%';
        }
        $rows = Database::all(
            "SELECT path, MIN(title) AS title, COUNT(*) AS views, COUNT(DISTINCT visitor_id) AS visitors,
                    AVG(NULLIF(duration,0)) AS avg_duration, AVG(scroll_depth) AS avg_scroll,
                    SUM(is_exit) AS exits
             FROM page_views
             WHERE $where
             GROUP BY path ORDER BY views $order LIMIT $limit OFFSET $offset",
            $bind
        );
        if ($withCount) {
            $total = (int) Database::value(
                "SELECT COUNT(DISTINCT path) FROM page_views WHERE $where",
                $bind
            );
            return ['rows' => $rows, 'total' => $total];
        }
        return $rows;
    }

    public static function landingPages(?array $siteIds, DateRange $range, int $limit = 10): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        return Database::all(
            "SELECT COALESCE(NULLIF(entry_path,''), '/') AS path, COUNT(*) AS sessions,
                    SUM(is_bounce) AS bounces
             FROM sessions
             WHERE $scope AND started_at >= ? AND started_at < ?
             GROUP BY entry_path ORDER BY sessions DESC LIMIT $limit",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
    }

    /** Landing page stats come from sessions; this variant groups by entry_path. */
    public static function entryPages(?array $siteIds, DateRange $range, int $limit = 10): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        return Database::all(
            "SELECT COALESCE(NULLIF(entry_path,''), '/') AS path, COUNT(*) AS sessions, SUM(is_bounce) AS bounces
             FROM sessions WHERE $scope AND started_at >= ? AND started_at < ?
             GROUP BY path ORDER BY sessions DESC LIMIT $limit",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
    }

    public static function exitPages(?array $siteIds, DateRange $range, int $limit = 10): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        return Database::all(
            "SELECT COALESCE(NULLIF(exit_path,''), '/') AS path, COUNT(*) AS exits
             FROM sessions WHERE $scope AND started_at >= ? AND started_at < ?
             GROUP BY path ORDER BY exits DESC LIMIT $limit",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
    }

    public static function referrers(?array $siteIds, DateRange $range, int $limit = 10): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        return Database::all(
            "SELECT referrer_host AS host, COUNT(*) AS sessions, COUNT(DISTINCT visitor_id) AS visitors
             FROM sessions
             WHERE $scope AND started_at >= ? AND started_at < ? AND referrer_host IS NOT NULL AND referrer_host <> ''
             GROUP BY referrer_host ORDER BY sessions DESC LIMIT $limit",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
    }

    public static function searchEngines(?array $siteIds, DateRange $range, int $limit = 10): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        return Database::all(
            "SELECT referrer_host AS host, COUNT(*) AS sessions
             FROM sessions
             WHERE $scope AND started_at >= ? AND started_at < ? AND source = 'organic'
               AND referrer_host IS NOT NULL AND referrer_host <> ''
             GROUP BY referrer_host ORDER BY sessions DESC LIMIT $limit",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
    }

    public static function campaigns(?array $siteIds, DateRange $range, int $limit = 10): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        return Database::all(
            "SELECT campaign, source, medium, COUNT(*) AS sessions, COUNT(DISTINCT visitor_id) AS visitors
             FROM sessions
             WHERE $scope AND started_at >= ? AND started_at < ? AND campaign IS NOT NULL AND campaign <> ''
             GROUP BY campaign, source, medium ORDER BY sessions DESC LIMIT $limit",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
    }

    /** Live sessions from the last activity window. */
    public static function realtime(?array $siteIds, int $limit = 100): array
    {
        [$scope, $params] = self::scope($siteIds, 's.website_id');
        $window = max(60, Settings::int('active_window') ?: 300);
        $since = date('Y-m-d H:i:s', time() - $window);

        $rows = Database::all(
            "SELECT s.id, s.session_uid, s.website_id, s.started_at, s.last_activity_at, s.duration, s.page_views,
                    s.entry_path, s.exit_path, s.referrer_host, s.source, s.country, s.city, s.device_type,
                    s.browser, s.os, s.screen_w, s.screen_h, s.is_new_visitor, s.visitor_id,
                    w.name AS website_name, w.url AS website_url,
                    (SELECT pv.path FROM page_views pv WHERE pv.session_id = s.id ORDER BY pv.id DESC LIMIT 1) AS current_path,
                    (SELECT pv.title FROM page_views pv WHERE pv.session_id = s.id ORDER BY pv.id DESC LIMIT 1) AS current_title
             FROM sessions s
             JOIN websites w ON w.id = s.website_id
             WHERE $scope AND s.last_activity_at >= ?
             ORDER BY s.last_activity_at DESC LIMIT $limit",
            array_merge($params, [$since])
        );

        $activeCount = (int) Database::value(
            "SELECT COUNT(*) FROM sessions s WHERE $scope AND s.last_activity_at >= ?",
            array_merge($params, [$since])
        );

        $bySite = Database::all(
            "SELECT w.id, w.name, COUNT(*) AS active
             FROM sessions s JOIN websites w ON w.id = s.website_id
             WHERE $scope AND s.last_activity_at >= ?
             GROUP BY w.id, w.name ORDER BY active DESC",
            array_merge($params, [$since])
        );

        $byPage = Database::all(
            "SELECT COALESCE(pv.path, '/') AS path, COUNT(*) AS active
             FROM sessions s
             LEFT JOIN page_views pv ON pv.id = (SELECT id FROM page_views WHERE session_id = s.id ORDER BY id DESC LIMIT 1)
             WHERE $scope AND s.last_activity_at >= ?
             GROUP BY path ORDER BY active DESC LIMIT 10",
            array_merge($params, [$since])
        );

        $byCountry = Database::all(
            "SELECT COALESCE(NULLIF(s.country,''),'Unknown') AS country, COUNT(*) AS active
             FROM sessions s WHERE $scope AND s.last_activity_at >= ?
             GROUP BY country ORDER BY active DESC LIMIT 8",
            array_merge($params, [$since])
        );

        $byDevice = Database::all(
            "SELECT s.device_type AS device, COUNT(*) AS active
             FROM sessions s WHERE $scope AND s.last_activity_at >= ?
             GROUP BY device ORDER BY active DESC",
            array_merge($params, [$since])
        );

        return [
            'active'    => $activeCount,
            'sessions'  => $rows,
            'by_site'   => $bySite,
            'by_page'   => $byPage,
            'by_country'=> $byCountry,
            'by_device' => $byDevice,
            'window'    => $window,
            'generated_at' => now(),
        ];
    }

    /** All websites with range metrics, health and uptime. */
    public static function websiteSummaries(DateRange $range): array
    {
        $sites = Database::all(
            'SELECT w.*,
                COALESCE(s.sessions,0) AS sessions, COALESCE(s.uniques,0) AS uniques,
                COALESCE(s.bounces,0) AS bounces, COALESCE(s.duration_sum,0) AS duration_sum,
                COALESCE(pv.views,0) AS page_views
             FROM websites w
             LEFT JOIN (
                SELECT website_id, COUNT(*) sessions, COUNT(DISTINCT visitor_id) uniques,
                       SUM(is_bounce) bounces, SUM(duration) duration_sum
                FROM sessions WHERE started_at >= ? AND started_at < ? GROUP BY website_id
             ) s ON s.website_id = w.id
             LEFT JOIN (
                SELECT website_id, COUNT(*) views FROM page_views
                WHERE created_at >= ? AND created_at < ? GROUP BY website_id
             ) pv ON pv.website_id = w.id
             ORDER BY sessions DESC, w.name ASC',
            [$range->start(), $range->endExclusive(), $range->start(), $range->endExclusive()]
        );

        $latest = [];
        foreach (Database::all(
            'SELECT u.* FROM website_uptime u
             JOIN (SELECT website_id, MAX(id) AS id FROM website_uptime GROUP BY website_id) t ON t.id = u.id'
        ) as $check) {
            $latest[(int) $check['website_id']] = $check;
        }

        $alerts = [];
        foreach (Database::all('SELECT website_id, COUNT(*) AS total FROM website_alerts WHERE is_resolved = 0 GROUP BY website_id') as $row) {
            $alerts[(int) $row['website_id']] = (int) $row['total'];
        }

        $uptime = [];
        foreach (Database::all(
            'SELECT website_id, COUNT(*) AS checks, SUM(is_up) AS up_checks, AVG(response_time_ms) AS avg_response
             FROM website_uptime WHERE checked_at >= ? GROUP BY website_id',
            [date('Y-m-d H:i:s', time() - 86400 * 30)]
        ) as $row) {
            $uptime[(int) $row['website_id']] = $row;
        }

        foreach ($sites as &$site) {
            $id = (int) $site['id'];
            $check = $latest[$id] ?? null;
            $site['latest_check'] = $check;
            $site['open_alerts'] = $alerts[$id] ?? 0;
            $checks = (int) ($uptime[$id]['checks'] ?? 0);
            $site['uptime_pct'] = $checks > 0 ? round((int) $uptime[$id]['up_checks'] / $checks * 100, 2) : null;
            $site['avg_response'] = isset($uptime[$id]['avg_response']) ? (int) round((float) $uptime[$id]['avg_response']) : null;
            $site['health'] = Sites::health($site, $check, $site['open_alerts']);
        }
        unset($site);

        return $sites;
    }

    public static function websiteTotals(?array $siteIds = null): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        $all = (int) Database::value("SELECT COUNT(*) FROM websites WHERE $scope", $params);
        $active = (int) Database::value("SELECT COUNT(*) FROM websites WHERE $scope AND status = 'active'", $params);
        $tracking = (int) Database::value("SELECT COUNT(*) FROM websites WHERE $scope AND tracking_enabled = 1", $params);
        return ['all' => $all, 'active' => $active, 'tracking' => $tracking];
    }

    public static function conversionStats(?array $siteIds, DateRange $range): array
    {
        [$scope, $params] = self::scope($siteIds, 'g.website_id');
        return Database::all(
            "SELECT g.id, g.name, g.goal_type, g.match_value, COUNT(c.id) AS conversions,
                    COUNT(DISTINCT c.visitor_id) AS visitors, COALESCE(SUM(c.value),0) AS total_value
             FROM analytics_goals g
             LEFT JOIN conversions c ON c.goal_id = g.id AND c.created_at >= ? AND c.created_at < ?
             WHERE $scope
             GROUP BY g.id, g.name, g.goal_type, g.match_value
             ORDER BY conversions DESC",
            array_merge([$range->start(), $range->endExclusive()], $params)
        );
    }

    /** Twelve months of traffic for one calendar year. */
    public static function monthlyTraffic(?array $siteIds, ?int $year = null): array
    {
        $year = $year ?: (int) date('Y');
        $start = sprintf('%d-01-01 00:00:00', $year);
        $end = sprintf('%d-01-01 00:00:00', $year + 1);
        [$scope, $params] = self::scope($siteIds, 'website_id');

        $sessions = Database::all(
            "SELECT MONTH(started_at) AS m, COUNT(*) AS sessions, COUNT(DISTINCT visitor_id) AS visitors,
                    SUM(is_bounce) AS bounces, SUM(duration) AS duration_sum
             FROM sessions WHERE $scope AND started_at >= ? AND started_at < ?
             GROUP BY MONTH(started_at)",
            array_merge($params, [$start, $end])
        );
        $views = Database::all(
            "SELECT MONTH(created_at) AS m, COUNT(*) AS views FROM page_views
             WHERE $scope AND created_at >= ? AND created_at < ? GROUP BY MONTH(created_at)",
            array_merge($params, [$start, $end])
        );
        $sessionMap = [];
        foreach ($sessions as $row) {
            $sessionMap[(int) $row['m']] = $row;
        }
        $viewMap = [];
        foreach ($views as $row) {
            $viewMap[(int) $row['m']] = (int) $row['views'];
        }
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $row = $sessionMap[$m] ?? null;
            $count = (int) ($row['sessions'] ?? 0);
            $out[] = [
                'month'        => date('F', mktime(0, 0, 0, $m, 1, $year)),
                'month_short'  => date('M', mktime(0, 0, 0, $m, 1, $year)),
                'sessions'     => $count,
                'visitors'     => (int) ($row['visitors'] ?? 0),
                'page_views'   => $viewMap[$m] ?? 0,
                'bounce_rate'  => $count > 0 ? round((int) $row['bounces'] / $count * 100, 1) : 0,
                'avg_duration' => $count > 0 ? (int) round((int) $row['duration_sum'] / $count) : 0,
            ];
        }
        return $out;
    }

    /** Last five years of traffic. */
    public static function yearlyTraffic(?array $siteIds, int $limit = 5): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        $sessions = Database::all(
            "SELECT YEAR(started_at) AS y, COUNT(*) AS sessions, COUNT(DISTINCT visitor_id) AS visitors
             FROM sessions WHERE $scope GROUP BY YEAR(started_at) ORDER BY y DESC LIMIT " . max(1, $limit),
            $params
        );
        $views = Database::all(
            "SELECT YEAR(created_at) AS y, COUNT(*) AS views FROM page_views
             WHERE $scope GROUP BY YEAR(created_at) ORDER BY y DESC LIMIT " . max(1, $limit),
            $params
        );
        $viewMap = [];
        foreach ($views as $row) {
            $viewMap[(int) $row['y']] = (int) $row['views'];
        }
        $out = [];
        foreach ($sessions as $row) {
            $out[] = [
                'year'       => (int) $row['y'],
                'sessions'   => (int) $row['sessions'],
                'visitors'   => (int) $row['visitors'],
                'page_views' => $viewMap[(int) $row['y']] ?? 0,
            ];
        }
        usort($out, static fn ($a, $b) => $a['year'] <=> $b['year']);
        return $out;
    }

    public static function customEvents(?array $siteIds, DateRange $range, int $limit = 20): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        return Database::all(
            "SELECT event_type, event_name, COUNT(*) AS total, COUNT(DISTINCT visitor_id) AS visitors,
                    COALESCE(SUM(value),0) AS total_value
             FROM tracking_events
             WHERE $scope AND created_at >= ? AND created_at < ?
             GROUP BY event_type, event_name ORDER BY total DESC LIMIT $limit",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
    }

    /** Top navigation transitions derived from ordered page views. */
    public static function navigationPaths(?array $siteIds, DateRange $range, int $limit = 10): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        $rows = Database::all(
            "SELECT session_id, path FROM page_views
             WHERE $scope AND created_at >= ? AND created_at < ?
             ORDER BY session_id ASC, id ASC LIMIT 8000",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
        $transitions = [];
        $previous = null;
        $previousSession = null;
        foreach ($rows as $row) {
            $sessionId = (int) $row['session_id'];
            if ($sessionId === $previousSession && $previous !== null && $previous !== $row['path']) {
                $key = $previous . "\x00" . $row['path'];
                if (!isset($transitions[$key])) {
                    $transitions[$key] = ['from' => $previous, 'to' => $row['path'], 'count' => 0];
                }
                $transitions[$key]['count']++;
            }
            $previous = $row['path'];
            $previousSession = $sessionId;
        }
        usort($transitions, static fn ($a, $b) => $b['count'] <=> $a['count']);
        return array_slice($transitions, 0, $limit);
    }

    /** Scroll depth buckets for page views. */
    public static function scrollDepth(?array $siteIds, DateRange $range): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        $rows = Database::all(
            "SELECT scroll_depth, COUNT(*) AS total FROM page_views
             WHERE $scope AND created_at >= ? AND created_at < ? AND scroll_depth IS NOT NULL
             GROUP BY scroll_depth",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
        $buckets = ['0-25%' => 0, '26-50%' => 0, '51-75%' => 0, '76-100%' => 0];
        foreach ($rows as $row) {
            $d = (int) $row['scroll_depth'];
            if ($d <= 25) {
                $buckets['0-25%'] += (int) $row['total'];
            } elseif ($d <= 50) {
                $buckets['26-50%'] += (int) $row['total'];
            } elseif ($d <= 75) {
                $buckets['51-75%'] += (int) $row['total'];
            } else {
                $buckets['76-100%'] += (int) $row['total'];
            }
        }
        $out = [];
        foreach ($buckets as $label => $count) {
            $out[] = ['label' => $label, 'total' => $count];
        }
        return $out;
    }

    public static function hourlyToday(?array $siteIds): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        $rows = Database::all(
            "SELECT HOUR(started_at) AS h, COUNT(*) AS sessions FROM sessions
             WHERE $scope AND started_at >= ? GROUP BY HOUR(started_at) ORDER BY h",
            array_merge($params, [today() . ' 00:00:00'])
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['h']] = (int) $row['sessions'];
        }
        $out = [];
        for ($h = 0; $h < 24; $h++) {
            $out[] = ['label' => sprintf('%02d:00', $h), 'sessions' => $map[$h] ?? 0];
        }
        return $out;
    }

    /** Per-website comparison with the previous period. */
    public static function comparison(?array $siteIds, DateRange $range): array
    {
        $previous = $range->previous();
        $current = self::compareRows($siteIds, $range);
        $before = self::compareRows($siteIds, $previous);

        $out = [];
        foreach ($current as $id => $row) {
            $prev = $before[$id] ?? ['sessions' => 0, 'uniques' => 0, 'page_views' => 0, 'bounces' => 0, 'duration_sum' => 0];
            $row = $row + $prev;
            $row['change_sessions'] = self::change((int) $row['sessions'], (int) ($prev['sessions'] ?? 0));
            $row['change_visitors'] = self::change((int) $row['uniques'], (int) ($prev['uniques'] ?? 0));
            $row['change_page_views'] = self::change((int) $row['page_views'], (int) ($prev['page_views'] ?? 0));
            $row['bounce_rate'] = (int) $row['sessions'] > 0 ? round((int) $row['bounces'] / (int) $row['sessions'] * 100, 1) : 0;
            $row['avg_duration'] = (int) $row['sessions'] > 0 ? (int) round((int) $row['duration_sum'] / (int) $row['sessions']) : 0;
            $out[$id] = $row;
        }
        return array_values($out);
    }

    private static function compareRows(?array $siteIds, DateRange $range): array
    {
        [$scope, $params] = self::scope($siteIds, 'w.id');
        $rows = Database::all(
            "SELECT w.id, w.name, w.status,
                    COALESCE(s.sessions,0) AS sessions, COALESCE(s.uniques,0) AS uniques,
                    COALESCE(s.bounces,0) AS bounces, COALESCE(s.duration_sum,0) AS duration_sum,
                    COALESCE(pv.views,0) AS page_views
             FROM websites w
             LEFT JOIN (
                 SELECT website_id, COUNT(*) sessions, COUNT(DISTINCT visitor_id) uniques,
                        SUM(is_bounce) bounces, SUM(duration) duration_sum
                 FROM sessions WHERE started_at >= ? AND started_at < ? GROUP BY website_id
             ) s ON s.website_id = w.id
             LEFT JOIN (
                 SELECT website_id, COUNT(*) views FROM page_views
                 WHERE created_at >= ? AND created_at < ? GROUP BY website_id
             ) pv ON pv.website_id = w.id
             WHERE $scope
             ORDER BY s.sessions DESC, w.name",
            array_merge([$range->start(), $range->endExclusive(), $range->start(), $range->endExclusive()], $params)
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['id']] = $row;
        }
        return $out;
    }

    private static function change(int $current, int $previous): ?float
    {
        if ($previous === 0) {
            return $current > 0 ? 100.0 : null;
        }
        return round(($current - $previous) / $previous * 100, 1);
    }

    /** Visits by weekday (all time in range). */
    public static function weekdayActivity(?array $siteIds, DateRange $range): array
    {
        [$scope, $params] = self::scope($siteIds, 'website_id');
        $rows = Database::all(
            "SELECT WEEKDAY(started_at) AS wd, COUNT(*) AS sessions FROM sessions
             WHERE $scope AND started_at >= ? AND started_at < ?
             GROUP BY WEEKDAY(started_at)",
            array_merge($params, [$range->start(), $range->endExclusive()])
        );
        $names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['wd']] = (int) $row['sessions'];
        }
        $out = [];
        foreach ($names as $i => $name) {
            $out[] = ['label' => $name, 'sessions' => $map[$i] ?? 0];
        }
        return $out;
    }

    /** Session details list with pagination for the behaviour/visitor pages. */
    public static function sessionsPage(?array $siteIds, DateRange $range, int $page = 1, int $perPage = 25, string $search = ''): array
    {
        $page = max(1, $page);
        $perPage = min(100, max(5, $perPage));
        $offset = ($page - 1) * $perPage;
        [$scope, $params] = self::scope($siteIds, 's.website_id');
        $where = "$scope AND s.started_at >= ? AND s.started_at < ?";
        $bind = array_merge($params, [$range->start(), $range->endExclusive()]);
        if ($search !== '') {
            $where .= ' AND (s.entry_path LIKE ? OR s.exit_path LIKE ? OR s.country LIKE ? OR s.browser LIKE ? OR w.name LIKE ?)';
            $like = '%' . $search . '%';
            $bind = array_merge($bind, [$like, $like, $like, $like, $like]);
        }
        $total = (int) Database::value(
            "SELECT COUNT(*) FROM sessions s JOIN websites w ON w.id = s.website_id WHERE $where",
            $bind
        );
        $rows = Database::all(
            "SELECT s.*, w.name AS website_name,
                    (SELECT pv.title FROM page_views pv WHERE pv.session_id = s.id ORDER BY pv.id DESC LIMIT 1) AS last_title
             FROM sessions s JOIN websites w ON w.id = s.website_id
             WHERE $where ORDER BY s.started_at DESC LIMIT $perPage OFFSET $offset",
            $bind
        );
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => (int) ceil($total / $perPage)];
    }

    /** Individual session timeline (all page views + events). */
    public static function sessionDetail(int $sessionId, ?array $siteIds): ?array
    {
        [$scope, $params] = self::scope($siteIds, 's.website_id');
        $session = Database::one(
            "SELECT s.*, w.name AS website_name, w.url AS website_url FROM sessions s
             JOIN websites w ON w.id = s.website_id WHERE s.id = ? AND $scope",
            array_merge([$sessionId], $params)
        );
        if (!$session) {
            return null;
        }
        $session['pageviews'] = Database::all('SELECT * FROM page_views WHERE session_id = ? ORDER BY id ASC', [$sessionId]);
        $session['events'] = Database::all('SELECT * FROM tracking_events WHERE session_id = ? ORDER BY id ASC', [$sessionId]);
        return $session;
    }
}
