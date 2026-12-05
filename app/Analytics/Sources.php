<?php

declare(strict_types=1);

namespace App\Analytics;

/**
 * Classifies referrers and UTM parameters into traffic source groups.
 */
final class Sources
{
    public const SEARCH_ENGINES = [
        'google', 'bing', 'yahoo', 'duckduckgo', 'baidu', 'yandex', 'ask', 'ecosia',
        'search.brave', 'startpage', 'qwant', 'naver', 'seznam', 'sogou',
    ];

    public const SOCIAL = [
        'facebook', 'fb', 'instagram', 't.co', 'twitter', 'x.com', 'linkedin', 'lnkd.in',
        'tiktok', 'pinterest', 'youtube', 'reddit', 'threads', 'snapchat', 'tumblr',
        'telegram', 'whatsapp', 'discord', 'quora', 'medium', 'mastodon',
    ];

    /**
     * @param array{campaign?:?string,medium?:?string,source?:?string,term?:?string,content?:?string} $utm
     * @return array{source:string,medium:?string,campaign:?string,campaign_term:?string,campaign_content:?string,referrer_host:?string}
     */
    public static function classify(?string $referrerUrl, ?string $currentHost, array $utm = []): array
    {
        $referrerUrl = trim((string) $referrerUrl);
        $referrerHost = $referrerUrl !== '' ? strtolower((string) parse_url($referrerUrl, PHP_URL_HOST)) : '';
        $currentHost = strtolower((string) $currentHost);

        if ($referrerHost !== '' && $currentHost !== '' && self::hostMatches($referrerHost, $currentHost)) {
            $referrerUrl = '';
            $referrerHost = '';
        }

        $utmSource = self::clean($utm['source'] ?? null);
        $utmMedium = self::clean($utm['medium'] ?? null);
        $campaign = self::clean($utm['campaign'] ?? null);
        $term = self::clean($utm['term'] ?? null);
        $content = self::clean($utm['content'] ?? null);

        $source = 'direct';
        $medium = null;

        if ($utmMedium !== null || $utmSource !== null || $campaign !== null) {
            $source = self::groupFromUtm($utmMedium, $utmSource);
            $medium = $utmMedium ?: 'campaign';
        } elseif ($referrerHost !== '') {
            if (self::hostInList($referrerHost, self::SEARCH_ENGINES)) {
                $source = 'organic';
                $medium = 'organic';
            } elseif (self::hostInList($referrerHost, self::SOCIAL)) {
                $source = 'social';
                $medium = 'social';
            } else {
                $source = 'referral';
                $medium = 'referral';
            }
        }

        return [
            'source'           => $source,
            'medium'           => $medium,
            'campaign'         => $campaign !== null ? substr($campaign, 0, 190) : null,
            'campaign_term'    => $term !== null ? substr($term, 0, 190) : null,
            'campaign_content' => $content !== null ? substr($content, 0, 190) : null,
            'referrer_host'    => $referrerHost !== '' ? substr($referrerHost, 0, 190) : null,
        ];
    }

    public static function isSearchHost(string $host): bool
    {
        return self::hostInList($host, self::SEARCH_ENGINES);
    }

    public static function groupFromUtm(?string $medium, ?string $source): string
    {
        $m = strtolower((string) $medium);
        $s = strtolower((string) $source);
        if (str_contains($m, 'cpc') || str_contains($m, 'ppc') || str_contains($m, 'paid') || str_contains($m, 'display')) {
            return 'paid';
        }
        if (str_contains($m, 'email') || str_contains($m, 'newsletter')) {
            return 'email';
        }
        if (str_contains($m, 'social') || self::hostInList($s, self::SOCIAL)) {
            return 'social';
        }
        if (str_contains($m, 'organic')) {
            return 'organic';
        }
        if (str_contains($m, 'referral') || $m === 'link') {
            return 'referral';
        }
        if ($m === '' && ($s === '' || $s === 'direct')) {
            return 'direct';
        }
        return 'campaign';
    }

    /** @param list<string> $list */
    private static function hostInList(string $host, array $list): bool
    {
        $host = preg_replace('/^www\./', '', strtolower($host)) ?? '';
        foreach ($list as $needle) {
            $needle = strtolower($needle);
            if ($host === $needle || str_ends_with($host, '.' . $needle) || str_starts_with($host, $needle . '.')) {
                return true;
            }
        }
        return false;
    }

    public static function hostMatches(string $a, string $b): bool
    {
        $a = preg_replace('/^www\./', '', strtolower($a)) ?? '';
        $b = preg_replace('/^www\./', '', strtolower($b)) ?? '';
        return $a === $b || str_ends_with($a, '.' . $b) || str_ends_with($b, '.' . $a);
    }

    private static function clean(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim(strip_tags((string) $value));
        if ($value === '' || strlen($value) > 190) {
            return $value === '' ? null : substr($value, 0, 190);
        }
        return $value;
    }
}
