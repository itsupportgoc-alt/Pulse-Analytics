<?php

declare(strict_types=1);

namespace App\Core;

use App\Analytics\DateRange;

/**
 * Dashboard request filters (website selection + date range).
 */
final class Filters
{
    /** Selected website id or null for "all websites". */
    public static function siteId(): ?int
    {
        $raw = $_GET['site'] ?? 'all';
        if ($raw === 'all' || $raw === '' || $raw === null) {
            return null;
        }
        $id = (int) $raw;
        if ($id > 0 && Database::value('SELECT id FROM websites WHERE id = ?', [$id])) {
            return $id;
        }
        return null;
    }

    public static function scopeIds(): ?array
    {
        $id = self::siteId();
        return $id === null ? null : [$id];
    }

    public static function range(): DateRange
    {
        return DateRange::fromRequest($_GET);
    }

    /** @return array<string,mixed> */
    public static function site(): ?array
    {
        $id = self::siteId();
        return $id ? Database::one('SELECT * FROM websites WHERE id = ?', [$id]) : null;
    }

    /** Keeps existing query params while overriding some. */
    public static function url(string $page, array $overrides = []): string
    {
        $query = array_merge($_GET, $overrides);
        $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');
        return url($page) . ($query ? '?' . http_build_query($query) : '');
    }

    /** @return list<int> selected ids from a multi-select (?sites[]=1&sites[]=2) */
    public static function multiSiteIds(): array
    {
        $raw = $_GET['sites'] ?? [];
        if (!is_array($raw)) {
            $raw = [$raw];
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = (int) $value;
            if ($id > 0 && Database::value('SELECT id FROM websites WHERE id = ?', [$id])) {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
    }
}
