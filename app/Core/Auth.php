<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session-based administrator authentication with lockout and audit logging.
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // The bundled desktop app keeps its own long-lived session so the local
        // operator is signed in only once. The website keeps the normal session
        // cookie and still requires a fresh login after signing out.
        $desktop = self::isDesktopApp();
        $lifetime = $desktop
            ? (int) config('security.desktop_session_lifetime', 2592000)
            : (int) config('security.session_lifetime', 7200);

        session_name($desktop
            ? (string) config('security.desktop_session_name', 'pulse_desktop')
            : (string) config('security.session_name', 'pulse_admin'));
        session_set_cookie_params([
            'lifetime' => $desktop ? $lifetime : 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => request_scheme() === 'https',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) $lifetime);
        session_start();

        if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > $lifetime) {
            self::logout();
            session_start();
        }
        $_SESSION['last_activity'] = time();
    }

    /** True only when served by the local desktop launcher (desktop/launch-pulse.ps1). */
    private static function isDesktopApp(): bool
    {
        return getenv('PULSE_DESKTOP_APP') === '1' || (bool) config('security.desktop_app', false);
    }

    /** @return array{ok:bool,message:string} */
    public static function attempt(string $email, string $password): array
    {
        $ip = client_ip();
        if (!RateLimiter::allow('login:' . ip_hash($ip), (int) config('security.login_max_attempts', 5) * 2, 900)) {
            return ['ok' => false, 'message' => 'Too many login attempts. Please wait a few minutes.'];
        }

        $user = Database::one('SELECT * FROM admin_users WHERE email = ? LIMIT 1', [strtolower(trim($email))]);
        $generic = ['ok' => false, 'message' => 'Invalid email or password.'];

        if (!$user) {
            password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
            return $generic;
        }
        if (!(int) $user['is_active']) {
            return ['ok' => false, 'message' => 'This account is disabled.'];
        }
        if ($user['locked_until'] && strtotime((string) $user['locked_until']) > time()) {
            return ['ok' => false, 'message' => 'Account temporarily locked after failed attempts.'];
        }
        if (!password_verify($password, (string) $user['password_hash'])) {
            $attempts = (int) $user['failed_attempts'] + 1;
            $lockUntil = null;
            if ($attempts >= (int) config('security.login_max_attempts', 5)) {
                $lockUntil = date('Y-m-d H:i:s', time() + (int) config('security.login_lockout_min', 15) * 60);
            }
            Database::update('admin_users', ['failed_attempts' => $attempts, 'locked_until' => $lockUntil], 'id = ?', [$user['id']]);
            Audit::log('login_failed', 'admin_user', (string) $user['id'], 'Failed login for ' . $user['email']);
            return $generic;
        }

        // Rehash if the algorithm changed.
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Database::update('admin_users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }

        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $user['id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['last_activity'] = time();
        Database::update('admin_users', [
            'failed_attempts' => 0,
            'locked_until'    => null,
            'last_login_at'   => now(),
            'last_login_ip'   => $ip,
        ], 'id = ?', [$user['id']]);
        Audit::log('login', 'admin_user', (string) $user['id'], 'Successful login');
        return ['ok' => true, 'message' => 'Welcome back.'];
    }

    public static function user(): ?array
    {
        self::boot();
        if (self::$user !== null) {
            return self::$user;
        }
        if (empty($_SESSION['admin_id'])) {
            return null;
        }
        $user = Database::one('SELECT id, name, email, role, is_active, last_login_at FROM admin_users WHERE id = ? LIMIT 1', [$_SESSION['admin_id']]);
        if (!$user || !(int) $user['is_active']) {
            self::logout();
            return null;
        }
        self::$user = $user;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && $u['role'] === 'admin';
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user !== null) {
            $tz = Settings::get('app_timezone');
            if ($tz !== '' && in_array($tz, timezone_identifiers_list(), true)) {
                date_default_timezone_set($tz);
            }
        }
        if ($user === null) {
            $target = $_SERVER['REQUEST_URI'] ?? '';
            $_SESSION['intended_url'] = $target;
            redirect_to('login.php');
        }
        return $user;
    }

    public static function requireAdmin(): array
    {
        $user = self::requireLogin();
        if ($user['role'] !== 'admin') {
            http_response_code(403);
            exit('Forbidden: administrator access required.');
        }
        return $user;
    }

    public static function logout(): void
    {
        self::boot();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        self::$user = null;
    }

    public static function updatePassword(int $userId, string $newPassword): void
    {
        Database::update('admin_users', [
            'password_hash'     => password_hash($newPassword, PASSWORD_DEFAULT),
            'failed_attempts'   => 0,
            'locked_until'      => null,
            'updated_at'        => now(),
        ], 'id = ?', [$userId]);
    }
}
