<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Core\Database;
use App\Core\Settings;

/**
 * Website lookup and origin validation helpers for tracking.
 */
final class Sites
{
    /** @return array<string,mixed>|null */
    public static function findByTrackingId(string $trackingId): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $trackingId)) {
            return null;
        }
        return Database::one('SELECT * FROM websites WHERE tracking_id = ? LIMIT 1', [$trackingId]);
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM websites WHERE id = ? LIMIT 1', [$id]);
    }

    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        return Database::all('SELECT * FROM websites ORDER BY name ASC');
    }

    /** @return list<array<string,mixed>> */
    public static function active(): array
    {
        return Database::all("SELECT * FROM websites WHERE status = 'active' ORDER BY name ASC");
    }

    /** Hosts a website is allowed to receive tracking data from. */
    public static function allowedHosts(array $website): array
    {
        $domain = strtolower((string) $website['domain']);
        $hosts = [$domain];
        if ($domain !== '') {
            $hosts[] = 'www.' . $domain;
            // Sub-paths may be served from subdomains (e.g. blog.example.com).
            $hosts[] = '*' . '.' . $domain;
        }
        return array_values(array_unique(array_filter($hosts)));
    }

    public static function urlBelongs(array $website, string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        return self::hostAllowed($website, $host);
    }

    public static function hostAllowed(array $website, string $host): bool
    {
        $host = strtolower($host);
        $domain = strtolower((string) $website['domain']);
        if ($domain === '') {
            return false;
        }
        return $host === $domain
            || $host === 'www.' . $domain
            || str_ends_with($host, '.' . $domain);
    }

    /** Canonical dashboard base URL used in tracking snippets. */
    public static function trackerBaseUrl(): string
    {
        $configured = trim(Settings::get('tracking_base_url'));
        $base = $configured !== '' ? $configured : (string) config('app.url', '');
        if ($base === '') {
            $base = request_base_url();
        }
        return rtrim($base, '/');
    }

    public static function snippet(array $website): string
    {
        return '<script defer src="' . self::trackerBaseUrl() . '/tracker.js" data-site-id="' . e((string) $website['tracking_id']) . '"></script>';
    }

    /** Current health for a website based on the latest uptime check. */
    public static function health(array $website, ?array $latestCheck, int $openAlerts = 0): array
    {
        if ($website['status'] === 'paused' || $website['status'] === 'archived') {
            return ['label' => 'Paused', 'class' => 'secondary'];
        }
        if (!$latestCheck) {
            return ['label' => 'Not checked', 'class' => 'secondary'];
        }
        if (!(int) $latestCheck['is_up']) {
            return ['label' => 'Offline', 'class' => 'danger'];
        }
        if ($openAlerts > 0) {
            return ['label' => 'Degraded', 'class' => 'warning'];
        }
        return ['label' => 'Online', 'class' => 'success'];
    }
}
