<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Key/value settings persisted in the `settings` table with a static cache.
 */
final class Settings
{
    /** @var array<string,string>|null */
    private static ?array $cache = null;

    public const DEFAULTS = [
        'app_name'                => 'Pulse Analytics',
        'app_timezone'            => 'Asia/Manila',
        'tracking_base_url'       => '',
        'retention_events_days'    => '180',
        'retention_pageviews_days' => '180',
        'retention_visitors_days'  => '365',
        'retention_sessions_days'  => '365',
        'retention_alerts_days'    => '180',
        'retention_audit_days'     => '365',
        'anonymize_ip'            => '1',
        'respect_dnt'             => '0',
        'track_bots'              => '0',
        'geo_enabled'             => '1',
        'consent_mode'            => 'inherit', // inherit | required
        'session_timeout'         => '1800',
        'active_window'           => '300',
        'uptime_timeout'          => '10',
        'slow_threshold_ms'       => '3000',
        'ssl_warn_days'           => '21',
        'uptime_enabled'          => '1',
        'alert_email'             => '',
        'email_alerts_enabled'    => '0',
        'report_timezone'         => 'Asia/Manila',
        'privacy_notice_url'      => '',
        'privacy_contact_email'   => '',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            $cached = BASE_PATH . '/storage/cache/settings.json';
            if (is_file($cached) && (time() - (int) filemtime($cached)) < 300) {
                $decoded = json_decode((string) file_get_contents($cached), true);
                if (is_array($decoded)) {
                    self::$cache = $decoded;
                    return self::$cache;
                }
            }
            try {
                foreach (Database::all('SELECT setting_key, setting_value FROM settings') as $row) {
                    self::$cache[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
                }
            } catch (\Throwable $e) {
                self::$cache = [];
            }
            self::writeCache();
        }
        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): string
    {
        $all = self::all();
        if (array_key_exists($key, $all)) {
            return (string) $all[$key];
        }
        if ($default !== null) {
            return $default;
        }
        return (string) (self::DEFAULTS[$key] ?? '');
    }

    public static function bool(string $key): bool
    {
        return in_array(self::get($key), ['1', 'true', 'on', 'yes'], true);
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function set(string $key, string $value): void
    {
        Database::query(
            'INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)',
            [$key, $value, now()]
        );
        self::$cache[$key] = $value;
        self::writeCache();
    }

    /** @param array<string,string> $values */
    public static function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            self::set((string) $key, (string) $value);
        }
    }

    private static function writeCache(): void
    {
        $dir = BASE_PATH . '/storage/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/settings.json', json_encode(self::$cache, JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
