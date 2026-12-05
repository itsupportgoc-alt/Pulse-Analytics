<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Synchroniser token CSRF protection for all state-changing requests.
 */
final class Csrf
{
    public static function token(): string
    {
        Auth::boot();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf_token'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $token = null): bool
    {
        Auth::boot();
        $expected = $_SESSION['csrf_token'] ?? '';
        $token = $token ?? ($_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        return $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    public static function requireValid(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Method not allowed.');
        }
        if (!self::verify()) {
            http_response_code(419);
            exit('Invalid security token. Refresh the page and try again.');
        }
    }
}
