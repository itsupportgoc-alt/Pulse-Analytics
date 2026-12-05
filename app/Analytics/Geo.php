<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Core\Database;
use App\Core\Settings;

/**
 * Privacy-conscious country lookup. Only the country/region/city is stored;
 * IP addresses are never persisted. Results are cached per /24 (IPv4) or /48
 * (IPv6) prefix for 30 days.
 */
final class Geo
{
    /** @return array{country:?string,region:?string,city:?string} */
    public static function lookup(string $ip): array
    {
        $empty = ['country' => null, 'region' => null, 'city' => null];

        // Cloudflare provides a reliable country header when the domain is proxied.
        $cf = strtoupper(trim((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
        if (preg_match('/^[A-Z]{2}$/', $cf) && $cf !== 'XX') {
            return ['country' => $cf, 'region' => null, 'city' => null];
        }

        if (!Settings::bool('geo_enabled') || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return $empty;
        }

        $provider = (string) config('tracking.geo.provider', 'ip-api');
        if ($provider === 'none' || $provider === '') {
            return $empty;
        }

        if (self::isPrivate($ip)) {
            return $empty;
        }

        $prefix = self::prefix($ip);
        try {
            $cached = Database::one('SELECT country_code, region, city, expires_at FROM geo_cache WHERE prefix = ?', [$prefix]);
            if ($cached) {
                if (strtotime((string) $cached['expires_at']) > time()) {
                    return [
                        'country' => $cached['country_code'] ?: null,
                        'region'  => $cached['region'] ?: null,
                        'city'    => $cached['city'] ?: null,
                    ];
                }
            } else {
                $cached = null;
            }
        } catch (\Throwable) {
            $cached = null;
        }

        $result = self::fetch($ip);
        if ($result === null) {
            // Cache the miss briefly so a failing provider does not slow every request.
            self::store($prefix, null, null, null, 3600);
            return $empty;
        }

        self::store($prefix, $result['country'], $result['region'], $result['city'], 86400 * 30);
        return $result;
    }

    /** @return array{country:?string,region:?string,city:?string}|null */
    private static function fetch(string $ip): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $timeout = max(1, (int) config('tracking.geo.timeout', 2));
        $url = 'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode,regionName,city';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_USERAGENT      => 'PulseAnalytics/1.0',
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($body) || $status !== 200) {
            return null;
        }
        $data = json_decode($body, true);
        if (!is_array($data) || ($data['status'] ?? '') !== 'success') {
            return null;
        }
        $country = strtoupper((string) ($data['countryCode'] ?? ''));
        return [
            'country' => preg_match('/^[A-Z]{2}$/', $country) ? $country : null,
            'region'  => isset($data['regionName']) ? substr((string) $data['regionName'], 0, 120) : null,
            'city'    => isset($data['city']) ? substr((string) $data['city'], 0, 120) : null,
        ];
    }

    private static function store(string $prefix, ?string $country, ?string $region, ?string $city, int $ttl): void
    {
        try {
            Database::query(
                'INSERT INTO geo_cache (prefix, country_code, region, city, expires_at) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE country_code = VALUES(country_code), region = VALUES(region), city = VALUES(city), expires_at = VALUES(expires_at)',
                [$prefix, $country, $region, $city, date('Y-m-d H:i:s', time() + $ttl)]
            );
        } catch (\Throwable $e) {
            log_exception($e);
        }
    }

    private static function prefix(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            return $parts[0] . '.' . $parts[1] . '.' . $parts[2] . '.0';
        }
        $packed = inet_pton($ip);
        if ($packed === false) {
            return $ip;
        }
        return bin2hex(substr($packed, 0, 6)) . '::/48';
    }

    public static function isPrivate(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    public static function countryName(?string $code): string
    {
        if (!$code) {
            return 'Unknown';
        }
        $names = [
            'PH' => 'Philippines', 'US' => 'United States', 'GB' => 'United Kingdom', 'CA' => 'Canada',
            'AU' => 'Australia', 'IN' => 'India', 'SG' => 'Singapore', 'JP' => 'Japan', 'KR' => 'South Korea',
            'CN' => 'China', 'HK' => 'Hong Kong', 'TW' => 'Taiwan', 'ID' => 'Indonesia', 'MY' => 'Malaysia',
            'TH' => 'Thailand', 'VN' => 'Vietnam', 'AE' => 'United Arab Emirates', 'SA' => 'Saudi Arabia',
            'DE' => 'Germany', 'FR' => 'France', 'IT' => 'Italy', 'ES' => 'Spain', 'NL' => 'Netherlands',
            'BR' => 'Brazil', 'MX' => 'Mexico', 'AR' => 'Argentina', 'ZA' => 'South Africa', 'NG' => 'Nigeria',
            'EG' => 'Egypt', 'TR' => 'Turkey', 'RU' => 'Russia', 'UA' => 'Ukraine', 'PL' => 'Poland',
            'SE' => 'Sweden', 'NO' => 'Norway', 'DK' => 'Denmark', 'FI' => 'Finland', 'IE' => 'Ireland',
            'PT' => 'Portugal', 'CH' => 'Switzerland', 'AT' => 'Austria', 'BE' => 'Belgium', 'NZ' => 'New Zealand',
            'PK' => 'Pakistan', 'BD' => 'Bangladesh', 'LK' => 'Sri Lanka', 'NP' => 'Nepal', 'KH' => 'Cambodia',
        ];
        return $names[strtoupper($code)] ?? strtoupper($code);
    }

    public static function flag(?string $code): string
    {
        if (!$code || !preg_match('/^[A-Z]{2}$/i', $code)) {
            return '🌐';
        }
        $code = strtoupper($code);
        $first = mb_chr(ord($code[0]) - 65 + 0x1F1E6, 'UTF-8');
        $second = mb_chr(ord($code[1]) - 65 + 0x1F1E6, 'UTF-8');
        return ($first ?: '') . ($second ?: '');
    }
}
