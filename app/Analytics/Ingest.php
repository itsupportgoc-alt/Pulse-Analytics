<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Core\Database;
use App\Core\Settings;
use Throwable;

/**
 * Validates and persists one tracking request from tracker.js.
 *
 * Security notes:
 *  - A tracking id only permits writing analytics for its own website.
 *  - Origin / Referer hosts are validated against the website domain, but are
 *    never the sole authentication (the tracking id is still required).
 *  - Raw IP addresses are never stored, only a salted hash (anonymised by default).
 */
final class Ingest
{
    private const ALLOWED_TYPES = ['pv', 'hb', 'event', 'exit'];

    /**
     * @param array<string,mixed> $site
     * @param array<string,mixed> $payload
     * @return array{status:int,reject?:string}
     */
    public static function handle(array $site, array $payload, string $ip, string $userAgent, ?string $origin, ?string $referer): array
    {
        if (!(int) $site['tracking_enabled'] || $site['status'] !== 'active') {
            return ['status' => 202, 'reject' => 'tracking_disabled'];
        }

        $type = (string) ($payload['t'] ?? 'pv');
        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            return ['status' => 400, 'reject' => 'invalid_type'];
        }

        // Origin validation (when the browser supplies one).
        $originHost = $origin ? (string) parse_url($origin, PHP_URL_HOST) : '';
        if ($originHost !== '' && !Sites::hostAllowed($site, $originHost)) {
            return ['status' => 403, 'reject' => 'origin_not_allowed'];
        }
        if ($originHost === '' && $referer) {
            $refHost = (string) parse_url($referer, PHP_URL_HOST);
            if ($refHost !== '' && !Sites::hostAllowed($site, $refHost)) {
                return ['status' => 403, 'reject' => 'referer_not_allowed'];
            }
        }

        if (Settings::bool('respect_dnt') && (($_SERVER['HTTP_DNT'] ?? '') === '1')) {
            return ['status' => 204, 'reject' => 'dnt'];
        }

        $ua = UserAgent::parse($userAgent);
        if ($ua['is_bot'] && !Settings::bool('track_bots')) {
            return ['status' => 204, 'reject' => 'bot'];
        }

        $url = safe_url((string) ($payload['url'] ?? ''));
        if ($url === '' || !Sites::urlBelongs($site, $url)) {
            return ['status' => 400, 'reject' => 'invalid_url'];
        }

        // tracker.js sends document.referrer in the payload; fall back to the header.
        $payloadReferrer = safe_url((string) ($payload['ref'] ?? ''));
        if ($payloadReferrer !== '') {
            $referer = $payloadReferrer;
        }
        $path = self::normalizePath((string) parse_url($url, PHP_URL_PATH));
        $title = mb_substr(trim(strip_tags((string) ($payload['title'] ?? ''))), 0, 255);

        $visitorUid = self::uid($payload['vid'] ?? '');
        $sessionUid = self::uid($payload['ses'] ?? '');
        if ($visitorUid === null || $sessionUid === null) {
            return ['status' => 400, 'reject' => 'invalid_identifier'];
        }

        $eventUid = strtolower(trim((string) ($payload['eid'] ?? '')));
        if ($type === 'pv' || $type === 'event') {
            if (!preg_match('/^[a-f0-9]{16,32}$/', $eventUid)) {
                return ['status' => 400, 'reject' => 'invalid_event_id'];
            }
            $eventUid = substr($eventUid, 0, 32);
        }

        $now = now();
        $websiteId = (int) $site['id'];

        try {
            [$visitor, $isNewVisitor] = self::visitor($site, $visitorUid, $ua, $ip, $referer, $payload);

            $session = Database::one(
                'SELECT * FROM sessions WHERE website_id = ? AND session_uid = ? LIMIT 1',
                [$websiteId, $sessionUid]
            );
            if (!$session) {
                $session = self::createSession($site, $visitor, $sessionUid, $url, $path, $ua, $ip, $referer, $payload, $isNewVisitor);
            }

            self::touchVisitor((int) $visitor['id'], $now);
            self::touchWebsite($site, $now);

            switch ($type) {
                case 'pv':
                    self::pageView($site, $session, $visitor, $url, $path, $title, $referer, $eventUid);
                    break;
                case 'hb':
                    self::heartbeat($session, $path, $payload);
                    break;
                case 'event':
                    self::customEvent($site, $session, $visitor, $payload, $url, $path, $eventUid);
                    break;
                case 'exit':
                    self::endSession($site, $session, $path, $payload);
                    break;
            }
        } catch (Throwable $e) {
            log_exception($e);
            return ['status' => 500, 'reject' => 'internal_error'];
        }

        return ['status' => 204];
    }

    private static function normalizePath(string $path): string
    {
        if ($path === '') {
            return '/';
        }
        return mb_substr($path, 0, 512);
    }

    private static function uid(mixed $raw): ?string
    {
        $uid = strtolower(trim((string) $raw));
        return preg_match('/^[a-f0-9]{16,32}$/', $uid) ? substr($uid, 0, 32) : null;
    }

    /** @return array{0:array<string,mixed>,1:bool} */
    private static function visitor(array $site, string $visitorUid, array $ua, string $ip, ?string $referer, array $payload): array
    {
        $existing = Database::one(
            'SELECT * FROM visitors WHERE website_id = ? AND visitor_uid = ? LIMIT 1',
            [$site['id'], $visitorUid]
        );
        if ($existing) {
            return [$existing, false];
        }

        $geo = Geo::lookup($ip);
        $refHost = $referer ? substr((string) parse_url($referer, PHP_URL_HOST), 0, 190) : null;
        $data = [
            'website_id'          => (int) $site['id'],
            'visitor_uid'         => $visitorUid,
            'first_seen_at'       => now(),
            'last_seen_at'        => now(),
            'sessions_count'      => 0,
            'page_views_count'    => 0,
            'first_country'       => $geo['country'],
            'first_device_type'   => $ua['device_type'],
            'first_browser'       => $ua['browser'],
            'first_os'            => $ua['os'],
            'first_referrer_host' => $refHost ?: null,
        ];
        try {
            Database::insert('visitors', $data);
            $data['id'] = (int) Database::pdo()->lastInsertId();
            return [$data, true];
        } catch (Throwable $e) {
            // Concurrent request created it first.
            $existing = Database::one(
                'SELECT * FROM visitors WHERE website_id = ? AND visitor_uid = ? LIMIT 1',
                [$site['id'], $visitorUid]
            );
            if ($existing) {
                return [$existing, false];
            }
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    private static function createSession(
        array $site,
        array $visitor,
        string $sessionUid,
        string $url,
        string $path,
        array $ua,
        string $ip,
        ?string $referer,
        array $payload,
        bool $isNewVisitor
    ): array {
        $geo = Geo::lookup($ip);
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $utm = [
            'source'  => $query['utm_source'] ?? null,
            'medium'  => $query['utm_medium'] ?? null,
            'campaign'=> $query['utm_campaign'] ?? null,
            'term'    => $query['utm_term'] ?? null,
            'content' => $query['utm_content'] ?? null,
        ];
        $currentHost = (string) parse_url($url, PHP_URL_HOST);
        $source = Sources::classify($referer, $currentHost, $utm);

        $screenW = isset($payload['sw']) ? max(0, min(65535, (int) $payload['sw'])) : null;
        $screenH = isset($payload['sh']) ? max(0, min(65535, (int) $payload['sh'])) : null;
        $lang = mb_substr((string) ($payload['lang'] ?? ''), 0, 20);
        $now = now();

        $data = [
            'website_id'       => (int) $site['id'],
            'visitor_id'       => (int) $visitor['id'],
            'session_uid'      => $sessionUid,
            'started_at'       => $now,
            'last_activity_at' => $now,
            'duration'         => 0,
            'page_views'       => 0,
            'is_bounce'        => 1,
            'is_new_visitor'   => $isNewVisitor ? 1 : 0,
            'entry_path'       => $path,
            'exit_path'        => $path,
            'entry_url'        => mb_substr($url, 0, 1024),
            'referrer_url'     => $referer ? mb_substr($referer, 0, 1024) : null,
            'referrer_host'    => $source['referrer_host'],
            'source'           => $source['source'],
            'medium'           => $source['medium'],
            'campaign'         => $source['campaign'],
            'campaign_term'    => $source['campaign_term'],
            'campaign_content' => $source['campaign_content'],
            'country'          => $geo['country'],
            'region'           => $geo['region'],
            'city'             => $geo['city'],
            'device_type'      => $ua['device_type'],
            'browser'          => $ua['browser'],
            'browser_version'  => $ua['browser_version'] ? mb_substr((string) $ua['browser_version'], 0, 30) : null,
            'os'               => $ua['os'],
            'os_version'       => $ua['os_version'] ? mb_substr((string) $ua['os_version'], 0, 30) : null,
            'screen_w'         => $screenW,
            'screen_h'         => $screenH,
            'language'         => $lang !== '' ? $lang : null,
            'ip_hash'          => ip_hash($ip),
            'user_agent'       => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at'       => $now,
        ];
        try {
            $id = Database::insert('sessions', $data);
            Database::query('UPDATE visitors SET sessions_count = sessions_count + 1, last_seen_at = ? WHERE id = ?', [$now, $visitor['id']]);
            $data['id'] = $id;
            return $data;
        } catch (Throwable $e) {
            $existing = Database::one('SELECT * FROM sessions WHERE website_id = ? AND session_uid = ? LIMIT 1', [$site['id'], $sessionUid]);
            if ($existing) {
                return $existing;
            }
            throw $e;
        }
    }

    private static function pageView(array $site, array $session, array $visitor, string $url, string $path, string $title, ?string $referer, string $eventUid): void
    {
        $websiteId = (int) $site['id'];
        $already = Database::value('SELECT id FROM page_views WHERE website_id = ? AND event_uid = ? LIMIT 1', [$websiteId, $eventUid]);
        if ($already) {
            return; // duplicate tracking event
        }

        $sessionId = (int) $session['id'];
        $isLanding = ((int) $session['page_views'] === 0) ? 1 : 0;

        // Close the previous page view of this session (duration + exit semantics).
        $previous = Database::one('SELECT id, created_at FROM page_views WHERE session_id = ? ORDER BY id DESC LIMIT 1', [$sessionId]);
        if ($previous) {
            $duration = max(0, min(3600, time() - (int) strtotime((string) $previous['created_at'])));
            Database::query('UPDATE page_views SET duration = ?, is_exit = 0 WHERE id = ?', [$duration, $previous['id']]);
        }

        Database::insert('page_views', [
            'website_id'   => $websiteId,
            'session_id'   => $sessionId,
            'visitor_id'   => (int) $visitor['id'],
            'event_uid'    => $eventUid,
            'url'          => mb_substr($url, 0, 1024),
            'path'         => $path,
            'title'        => $title !== '' ? $title : null,
            'referrer_url' => $referer ? mb_substr($referer, 0, 1024) : null,
            'is_landing'   => $isLanding,
            'is_exit'      => 1,
            'created_at'   => now(),
        ]);

        $newBounce = ((int) $session['page_views'] + 1) > 1 ? 0 : 1;
        Database::query(
            'UPDATE sessions SET page_views = page_views + 1, last_activity_at = ?, exit_path = ?,
                duration = GREATEST(0, TIMESTAMPDIFF(SECOND, started_at, ?)), is_bounce = ?
             WHERE id = ?',
            [now(), $path, now(), $newBounce, $sessionId]
        );
        Database::query('UPDATE visitors SET page_views_count = page_views_count + 1, last_seen_at = ? WHERE id = ?', [now(), $visitor['id']]);

        self::matchGoals($site, $session, $visitor, 'pageview', $path, null, $path);
    }

    private static function heartbeat(array $session, string $path, array $payload): void
    {
        $sessionId = (int) $session['id'];
        $scroll = isset($payload['sd']) ? max(0, min(100, (int) $payload['sd'])) : null;
        Database::query(
            'UPDATE sessions SET last_activity_at = ?, duration = GREATEST(0, TIMESTAMPDIFF(SECOND, started_at, ?)) WHERE id = ?',
            [now(), now(), $sessionId]
        );
        if ($scroll !== null) {
            $last = (int) Database::value('SELECT id FROM page_views WHERE session_id = ? ORDER BY id DESC LIMIT 1', [$sessionId]);
            if ($last > 0) {
                Database::query(
                    'UPDATE page_views SET scroll_depth = GREATEST(COALESCE(scroll_depth,0), ?),
                        duration = GREATEST(COALESCE(duration,0), LEAST(3600, TIMESTAMPDIFF(SECOND, created_at, ?)))
                     WHERE id = ?',
                    [$scroll, now(), $last]
                );
            }
        }
        // Update the current page path when navigating within a SPA without a new pageview.
        if ($path !== '') {
            Database::query('UPDATE sessions SET exit_path = ? WHERE id = ?', [$path, $sessionId]);
        }
    }

    private static function customEvent(array $site, array $session, array $visitor, array $payload, string $url, string $path, string $eventUid): void
    {
        $type = strtolower((string) ($payload['et'] ?? 'custom'));
        if (!in_array($type, ['custom', 'outbound', 'download', 'form'], true)) {
            $type = 'custom';
        }
        $name = mb_substr(trim(strip_tags((string) ($payload['name'] ?? 'event'))), 0, 120);
        if ($name === '') {
            $name = 'event';
        }
        $value = isset($payload['value']) && is_numeric($payload['value']) ? round((float) $payload['value'], 2) : null;
        $meta = isset($payload['props']) && is_array($payload['props']) ? json_encode($payload['props'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

        $already = Database::value('SELECT id FROM tracking_events WHERE website_id = ? AND event_uid = ? LIMIT 1', [$site['id'], $eventUid]);
        if ($already) {
            return;
        }

        Database::insert('tracking_events', [
            'website_id' => (int) $site['id'],
            'session_id' => (int) $session['id'],
            'visitor_id' => (int) $visitor['id'],
            'event_uid'  => $eventUid,
            'event_type' => $type,
            'event_name' => $name,
            'url'        => mb_substr($url, 0, 1024),
            'path'       => $path,
            'value'      => $value,
            'metadata'   => $meta,
            'created_at' => now(),
        ]);
        Database::query(
            'UPDATE sessions SET events_count = events_count + 1, last_activity_at = ?,
                duration = GREATEST(0, TIMESTAMPDIFF(SECOND, started_at, ?)) WHERE id = ?',
            [now(), now(), (int) $session['id']]
        );

        self::matchGoals($site, $session, $visitor, $type, $name, $value, $path);
    }

    private static function endSession(array $site, array $session, string $path, array $payload): void
    {
        $sessionId = (int) $session['id'];
        $duration = max(0, min(86400, (int) ($payload['d'] ?? (time() - (int) strtotime((string) $session['started_at'])))));
        Database::query(
            'UPDATE sessions SET last_activity_at = ?, ended_at = ?, duration = GREATEST(duration, ?), exit_path = ? WHERE id = ?',
            [now(), now(), $duration, $path !== '' ? $path : $session['exit_path'], $sessionId]
        );
        $last = Database::one('SELECT id FROM page_views WHERE session_id = ? ORDER BY id DESC LIMIT 1', [$sessionId]);
        if ($last) {
            Database::query('UPDATE page_views SET is_exit = 1, duration = GREATEST(COALESCE(duration,0), ?) WHERE id = ?', [$duration, $last['id']]);
        }

        // Duration / page-count goals are evaluated when the visit ends.
        $fresh = Database::one('SELECT * FROM sessions WHERE id = ?', [$sessionId]);
        if ($fresh) {
            $visitor = Database::one('SELECT * FROM visitors WHERE id = ?', [$fresh['visitor_id']]);
            if ($visitor) {
                self::matchGoals($site, $fresh, $visitor, 'session', '', null, $path);
                self::matchGoals($site, $fresh, $visitor, 'pages', '', null, $path);
            }
        }
    }

    private static function matchGoals(array $site, array $session, array $visitor, string $trigger, string $name, ?float $value, string $path): void
    {
        $goals = Database::all('SELECT * FROM analytics_goals WHERE website_id = ? AND is_active = 1', [$site['id']]);
        if (!$goals) {
            return;
        }
        if ($trigger === 'custom') {
            $trigger = 'custom_event';
        }
        foreach ($goals as $goal) {
            $type = (string) $goal['goal_type'];
            $match = (string) $goal['match_value'];
            $hit = false;

            if ($trigger === 'pageview' && $type === 'pageview') {
                $hit = $match === '' || $path === $match || str_contains($path, $match);
            } elseif ($type === $trigger && in_array($type, ['custom_event', 'download', 'outbound'], true)) {
                $hit = $match === '' || strcasecmp($match, $name) === 0 || str_contains(strtolower($name), strtolower($match));
            } elseif ($trigger === 'session' && $type === 'session_duration') {
                $hit = (int) $session['duration'] >= max(1, (int) $match);
            } elseif ($trigger === 'pages' && $type === 'pages_per_session') {
                $hit = (int) $session['page_views'] >= max(1, (int) $match);
            }

            if ($hit) {
                try {
                    Database::query(
                        'INSERT IGNORE INTO conversions (website_id, goal_id, session_id, visitor_id, value, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                        [(int) $site['id'], (int) $goal['id'], (int) $session['id'], (int) $visitor['id'], $value, now()]
                    );
                } catch (Throwable $e) {
                    log_exception($e);
                }
            }
        }
    }

    private static function touchVisitor(int $visitorId, string $now): void
    {
        Database::query('UPDATE visitors SET last_seen_at = ? WHERE id = ?', [$now, $visitorId]);
    }

    private static function touchWebsite(array $site, string $now): void
    {
        $data = ['last_event_at' => $now];
        if (empty($site['tracking_verified_at'])) {
            $data['tracking_verified_at'] = $now;
        }
        Database::update('websites', $data, 'id = ?', [$site['id']]);
    }
}
