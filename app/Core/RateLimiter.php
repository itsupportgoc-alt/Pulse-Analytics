<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Fixed-window rate limiter backed by MySQL (shared by all PHP workers).
 */
final class RateLimiter
{
    /** Returns true when the request is allowed. */
    public static function allow(string $bucket, int $limit, int $windowSeconds): bool
    {
        if ($limit <= 0) {
            return true;
        }
        $now = time();
        $windowStart = intdiv($now, $windowSeconds) * $windowSeconds;
        try {
            Database::query(
                'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE hits = hits + 1',
                [substr($bucket, 0, 190), $windowStart]
            );
            $hits = (int) Database::value('SELECT hits FROM rate_limits WHERE bucket = ? AND window_start = ?', [substr($bucket, 0, 190), $windowStart]);
            return $hits <= $limit;
        } catch (\Throwable $e) {
            log_exception($e);
            return true; // fail open so analytics never breaks over limits
        }
    }

    /** Remove old windows. */
    public static function cleanup(): int
    {
        return Database::delete('rate_limits', 'window_start < ?', [time() - 86400]);
    }
}
