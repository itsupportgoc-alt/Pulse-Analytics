<?php

declare(strict_types=1);

/** Read a dot-notated config value. */
function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['config'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Escape output for HTML contexts. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Absolute dashboard URL for a relative path. */
function app_url(string $path = ''): string
{
    $base = rtrim((string) config('app.url', ''), '/');
    if ($base === '') {
        $base = request_base_url();
    }
    return $base . '/' . ltrim($path, '/');
}

/** Detected origin of the current request (scheme://host[:port]). */
function request_base_url(): string
{
    if (PHP_SAPI === 'cli') {
        return 'http://localhost';
    }
    return request_scheme() . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

function request_scheme(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return $https ? 'https' : 'http';
}

/** Base path the dashboard is served from, e.g. "/analytics" or "". */
function base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
    // dirname() returns backslash separators on Windows, which would turn every
    // generated URL into "\/path" and break assets, so normalise it again.
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    // API files live one level deeper: /api/collect.php -> root
    if (preg_match('#/api$#', $dir)) {
        $dir = substr($dir, 0, -4);
    }
    return $dir === '.' ? '' : $dir;
}

/** Relative link to a dashboard page. */
function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

/** Relative link to a public asset. */
function asset(string $path): string
{
    return base_path() . '/assets/' . ltrim($path, '/');
}

function redirect_to(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

/** Escape a JSON payload for inline <script> use. */
function json_attr(mixed $value): string
{
    return e(json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/** JSON safe to embed directly inside an inline <script> block. */
function js_json(mixed $value): string
{
    return (string) json_encode(
        $value,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
}

/** Current local (app timezone) datetime string. */
function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function format_number(int|float|null $n, int $decimals = 0): string
{
    return number_format((float) ($n ?? 0), $decimals);
}

function format_percent(float|int|null $value, int $decimals = 1): string
{
    return number_format((float) ($value ?? 0), $decimals) . '%';
}

function format_duration(int|float|null $seconds): string
{
    $seconds = (int) round((float) ($seconds ?? 0));
    if ($seconds < 60) {
        return $seconds . 's';
    }
    $minutes = intdiv($seconds, 60);
    $rest = $seconds % 60;
    if ($minutes < 60) {
        return $minutes . 'm ' . $rest . 's';
    }
    $hours = intdiv($minutes, 60);
    return $hours . 'h ' . ($minutes % 60) . 'm';
}

/** Human "time ago" for a stored datetime. */
function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return 'never';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return 'unknown';
    }
    $diff = time() - $ts;
    if ($diff < 0) {
        $diff = 0;
    }
    if ($diff < 60) {
        return $diff . 's ago';
    }
    if ($diff < 3600) {
        return intdiv($diff, 60) . 'm ago';
    }
    if ($diff < 86400) {
        return intdiv($diff, 3600) . 'h ago';
    }
    if ($diff < 604800) {
        return intdiv($diff, 86400) . 'd ago';
    }
    return date('M j, Y', $ts);
}

function format_datetime(?string $datetime, string $format = 'M j, Y H:i'): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts ? date($format, $ts) : '—';
}

/** Random URL-safe identifier. */
function random_token(int $bytes = 16): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

/** 24-char lowercase hex tracking id. */
function new_tracking_id(): string
{
    return bin2hex(random_bytes(12));
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $trusted = (array) config('security.trusted_proxies', []);
    if (in_array($ip, $trusted, true)) {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                $ip = $first;
            }
        }
    }
    return $ip;
}

function ip_hash(string $ip): string
{
    $salt = (string) config('db.name', 'pulse') . '|' . (string) config('app.name', 'pulse');
    if ((bool) config('tracking.anonymize_ip', true)) {
        $ip = anonymize_ip($ip);
    }
    return hash('sha256', $salt . '|' . $ip);
}

function anonymize_ip(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $parts = explode('.', $ip);
        $parts[3] = '0';
        return implode('.', $parts);
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $expanded = inet_ntop(inet_pton($ip) ?: '');
        if ($expanded !== false) {
            $parts = explode(':', $expanded);
            return implode(':', array_slice($parts, 0, 4)) . '::';
        }
    }
    return $ip;
}

/** Normalise a URL to scheme + host (+ path if provided). */
function normalize_domain(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . $url;
    }
    $host = parse_url($url, PHP_URL_HOST);
    return strtolower((string) ($host ?: ''));
}

/** Validate that a URL is http(s) and safe to link. */
function safe_url(?string $url): string
{
    $url = trim((string) $url);
    if ($url === '' || strlen($url) > 1024) {
        return '';
    }
    if (!preg_match('#^https?://#i', $url)) {
        return '';
    }
    return $url;
}

/** Shorten long display strings. */
function str_limit(?string $value, int $limit = 60): string
{
    $value = (string) $value;
    if (mb_strlen($value) <= $limit) {
        return $value;
    }
    return mb_substr($value, 0, $limit - 1) . '…';
}

function log_exception(Throwable $e): void
{
    $line = sprintf(
        "[%s] %s: %s in %s:%d\n%s\n",
        now(),
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    );
    $dir = BASE_PATH . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
}

/** Send standard security headers for HTML pages. */
function security_headers(bool $allowFrames = false): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-XSS-Protection: 0');
    if (!$allowFrames) {
        header('X-Frame-Options: DENY');
    }
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; font-src 'self' data: https://cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'");
    if (request_scheme() === 'https') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/** ISO date validation. */
function is_valid_date(?string $date): bool
{
    if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return checkdate($m, $d, $y);
}

/** Truncate long labels used in tables. */
function host_of(?string $url): string
{
    $host = parse_url((string) $url, PHP_URL_HOST);
    return strtolower((string) ($host ?: ''));
}

/** Queue a one-time flash message. */
function flash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        \App\Core\Auth::boot();
    }
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** @return list<array{type:string,message:string}> */
function flashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return [];
    }
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $items;
}

function old(string $key, string $default = ''): string
{
    return e((string) ($_POST[$key] ?? $default));
}

/** Current script name, used as a filter form target. */
function current_page(): string
{
    return basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
}

/** Change badge for a percentage delta. */
function delta_badge(?float $change): string
{
    if ($change === null) {
        return '<span class="delta flat">—</span>';
    }
    $class = $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat');
    $icon = $change > 0 ? 'fa-arrow-trend-up' : ($change < 0 ? 'fa-arrow-trend-down' : 'fa-minus');
    $sign = $change > 0 ? '+' : '';
    return '<span class="delta ' . $class . '"><i class="fa-solid ' . $icon . '"></i> ' . $sign . e(number_format($change, 1)) . '%</span>';
}
