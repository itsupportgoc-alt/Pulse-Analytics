<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Core\Database;
use App\Core\Settings;

/**
 * Website availability + SSL monitoring. Completely separate from visitor analytics.
 */
final class Uptime
{
    /**
     * @param array<string,mixed> $site
     * @return array<string,mixed> the stored check row
     */
    public static function check(array $site): array
    {
        $url = (string) $site['url'];
        $timeout = max(3, Settings::int('uptime_timeout') ?: (int) config('uptime.timeout', 10));

        $started = microtime(true);
        $ch = curl_init($url);
        $handle = fopen('php://temp', 'w+');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER  => false,
            CURLOPT_WRITEFUNCTION   => static function ($ch, string $data) use ($handle): int {
                return (int) fwrite($handle, $data);
            },
            CURLOPT_TIMEOUT         => $timeout,
            CURLOPT_CONNECTTIMEOUT  => min(5, $timeout),
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 5,
            CURLOPT_USERAGENT       => 'Mozilla/5.0 (compatible; PulseAnalyticsUptime/1.0; +' . request_base_url() . ')',
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_SSL_VERIFYHOST  => 2,
            CURLOPT_ENCODING        => '',
            CURLOPT_HTTPHEADER      => ['Cache-Control: no-cache'],
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $totalMs = (int) round((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
        $error = curl_error($ch) ?: null;
        curl_close($ch);
        if (is_resource($handle)) {
            fclose($handle);
        }

        $isUp = $status >= 200 && $status < 400;
        $elapsedMs = (int) round((microtime(true) - $started) * 1000);

        $ssl = ['valid' => null, 'expires_at' => null, 'days_left' => null];
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme === 'https') {
            $ssl = self::sslInfo((string) parse_url($url, PHP_URL_HOST), $timeout);
        }

        $checkedAt = now();
        $data = [
            'website_id'       => (int) $site['id'],
            'checked_at'       => $checkedAt,
            'http_status'      => $status > 0 ? $status : null,
            'response_time_ms' => $totalMs > 0 ? $totalMs : $elapsedMs,
            'is_up'            => $isUp ? 1 : 0,
            'ssl_valid'        => $ssl['valid'],
            'ssl_expires_at'   => $ssl['expires_at'],
            'ssl_days_left'    => $ssl['days_left'],
            'error_message'    => $error ? mb_substr($error, 0, 255) : ($isUp ? null : 'HTTP status ' . $status),
        ];
        $id = Database::insert('website_uptime', $data);
        $data['id'] = $id;

        self::evaluateAlerts($site, $data);

        return $data;
    }

    /**
     * @return array{valid:?bool,expires_at:?string,days_left:?int}
     */
    public static function sslInfo(string $host, int $timeout = 5): array
    {
        $empty = ['valid' => null, 'expires_at' => null, 'days_left' => null];
        if ($host === '') {
            return $empty;
        }
        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'SNI_enabled'       => true,
                'peer_name'         => $host,
            ],
        ]);
        $errno = 0;
        $errstr = '';
        $client = @stream_socket_client(
            'ssl://' . $host . ':443',
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );
        if (!$client) {
            return ['valid' => false, 'expires_at' => null, 'days_left' => null];
        }
        $params = stream_context_get_params($client);
        fclose($client);

        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        if (!$cert) {
            return ['valid' => false, 'expires_at' => null, 'days_left' => null];
        }
        $parsed = @openssl_x509_parse($cert);
        if (!is_array($parsed) || empty($parsed['validTo_time_t'])) {
            return ['valid' => false, 'expires_at' => null, 'days_left' => null];
        }
        $expires = (int) $parsed['validTo_time_t'];
        $daysLeft = (int) floor(($expires - time()) / 86400);
        return [
            'valid'      => $daysLeft >= 0,
            'expires_at' => date('Y-m-d', $expires),
            'days_left'  => $daysLeft,
        ];
    }

    /** @param array<string,mixed> $site @param array<string,mixed> $check */
    private static function evaluateAlerts(array $site, array $check): void
    {
        $siteId = (int) $site['id'];
        $name = (string) $site['name'];
        $slowThreshold = max(500, Settings::int('slow_threshold_ms') ?: 3000);
        $sslWarnDays = max(1, Settings::int('ssl_warn_days') ?: 21);

        if (!(int) $check['is_up']) {
            $status = (int) ($check['http_status'] ?? 0);
            if ($status >= 500) {
                self::openAlert($siteId, 'server_error', 'critical', $name . ' returned HTTP ' . $status . '.');
            } else {
                $reason = $check['error_message'] ?: ('HTTP ' . ($status ?: 'no response'));
                self::openAlert($siteId, 'offline', 'critical', $name . ' is offline: ' . $reason);
            }
        } else {
            self::resolveAlert($siteId, 'offline');
            self::resolveAlert($siteId, 'server_error');
        }

        if ((int) $check['is_up'] && $check['response_time_ms'] !== null && (int) $check['response_time_ms'] > $slowThreshold) {
            self::openAlert($siteId, 'slow', 'warning', $name . ' responded in ' . (int) $check['response_time_ms'] . ' ms (threshold ' . $slowThreshold . ' ms).');
        } elseif ((int) $check['is_up'] && $check['response_time_ms'] !== null && (int) $check['response_time_ms'] <= (int) ($slowThreshold * 0.8)) {
            self::resolveAlert($siteId, 'slow');
        }

        if ($check['ssl_days_left'] !== null) {
            if ((int) $check['ssl_days_left'] < 0) {
                self::openAlert($siteId, 'ssl_expired', 'critical', $name . ' SSL certificate has expired.');
                self::resolveAlert($siteId, 'ssl_expiring');
            } elseif ((int) $check['ssl_days_left'] <= $sslWarnDays) {
                self::openAlert($siteId, 'ssl_expiring', 'warning', $name . ' SSL certificate expires in ' . (int) $check['ssl_days_left'] . ' days.');
                self::resolveAlert($siteId, 'ssl_expired');
            } else {
                self::resolveAlert($siteId, 'ssl_expiring');
                self::resolveAlert($siteId, 'ssl_expired');
            }
        }

        // Tracking can silently die while the site stays online.
        if ($site['status'] === 'active' && (int) $site['tracking_enabled'] === 1) {
            if (!empty($site['tracking_verified_at']) && !empty($site['last_event_at'])
                && strtotime((string) $site['last_event_at']) < time() - 86400 * 7) {
                self::openAlert($siteId, 'tracking_inactive', 'info', $name . ' has not sent tracking data for over 7 days.');
            }
        }
    }

    private static function openAlert(int $siteId, string $type, string $severity, string $message): void
    {
        $existing = Database::one(
            'SELECT id FROM website_alerts WHERE website_id = ? AND alert_type = ? AND is_resolved = 0 ORDER BY id DESC LIMIT 1',
            [$siteId, $type]
        );
        if ($existing) {
            Database::update('website_alerts', [
                'severity'     => $severity,
                'message'      => mb_substr($message, 0, 500),
                'last_seen_at' => now(),
            ], 'id = ?', [$existing['id']]);
            return;
        }
        $id = Database::insert('website_alerts', [
            'website_id'   => $siteId,
            'alert_type'   => $type,
            'severity'     => $severity,
            'message'      => mb_substr($message, 0, 500),
            'is_resolved'  => 0,
            'triggered_at' => now(),
            'last_seen_at' => now(),
        ]);
        self::notify($siteId, $type, $severity, $message);
    }

    private static function resolveAlert(int $siteId, string $type): void
    {
        Database::query(
            'UPDATE website_alerts SET is_resolved = 1, resolved_at = ? WHERE website_id = ? AND alert_type = ? AND is_resolved = 0',
            [now(), $siteId, $type]
        );
    }

    private static function notify(int $siteId, string $type, string $severity, string $message): void
    {
        if (!Settings::bool('email_alerts_enabled') || !(bool) config('mail.enabled', false)) {
            return;
        }
        $site = Database::one('SELECT name, alert_email FROM websites WHERE id = ?', [$siteId]);
        $to = trim((string) ($site['alert_email'] ?? '')) ?: Settings::get('alert_email');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $subject = '[' . ($severity === 'critical' ? 'CRITICAL' : 'Alert') . '] ' . ($site['name'] ?? 'Website') . ' — ' . $type;
        $headers = 'From: ' . (string) config('mail.from', 'analytics@localhost') . "\r\nContent-Type: text/plain; charset=utf-8\r\n";
        @mail($to, $subject, $message . "\n\nDetected " . now() . "\n", $headers);
        Database::query(
            'UPDATE website_alerts SET notified_at = ? WHERE website_id = ? AND alert_type = ? AND is_resolved = 0 AND notified_at IS NULL',
            [now(), $siteId, $type]
        );
    }

    /** Check every eligible website. @return array<string,mixed> */
    public static function checkAll(): array
    {
        if (!Settings::bool('uptime_enabled')) {
            return ['skipped' => true, 'reason' => 'Uptime monitoring is disabled in settings.'];
        }
        $sites = Database::all("SELECT * FROM websites WHERE status = 'active' AND check_uptime = 1 ORDER BY id");
        $results = [];
        foreach ($sites as $site) {
            try {
                $check = self::check($site);
                $results[] = [
                    'site'        => $site['name'],
                    'up'          => (bool) $check['is_up'],
                    'status'      => $check['http_status'],
                    'response_ms' => $check['response_time_ms'],
                    'ssl_days'    => $check['ssl_days_left'],
                ];
            } catch (\Throwable $e) {
                log_exception($e);
                $results[] = ['site' => $site['name'], 'up' => false, 'error' => $e->getMessage()];
            }
        }
        return ['checked' => count($results), 'results' => $results];
    }

    /** @return list<array<string,mixed>> */
    public static function history(int $siteId, int $limit = 60): array
    {
        return Database::all(
            'SELECT * FROM website_uptime WHERE website_id = ? ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)),
            [$siteId]
        );
    }

    public static function uptimePercent(int $siteId, int $days = 30): ?float
    {
        $row = Database::one(
            'SELECT COUNT(*) AS checks, SUM(is_up) AS up_checks FROM website_uptime
             WHERE website_id = ? AND checked_at >= ?',
            [$siteId, date('Y-m-d H:i:s', time() - 86400 * $days)]
        );
        if (!$row || (int) $row['checks'] === 0) {
            return null;
        }
        return round((int) $row['up_checks'] / (int) $row['checks'] * 100, 2);
    }
}
