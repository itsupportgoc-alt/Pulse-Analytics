<?php

declare(strict_types=1);

/**
 * Application bootstrap: config, autoloading, error handling, helpers.
 * Every entry point (public pages, API, cron) includes this file.
 */

define('BASE_PATH', dirname(__DIR__));
define('APP_START', microtime(true));

$configFile = BASE_PATH . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Configuration missing. Copy config/config.sample.php to config/config.php and edit it.\n");
}

/** @var array<string,mixed> $GLOBALS['config'] */
$GLOBALS['config'] = require $configFile;

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, 4));
    $file = BASE_PATH . '/app/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH . '/app/helpers.php';

// Enforce HTTPS for every web request when enabled in config.
if (PHP_SAPI !== 'cli'
    && (bool) config('security.force_https', false)
    && request_scheme() !== 'https'
    && !empty($_SERVER['HTTP_HOST'])) {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

$debug = (bool) config('app.debug', false);
date_default_timezone_set((string) config('app.timezone', 'Asia/Manila'));
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
$logDir = BASE_PATH . '/storage/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0775, true);
}
ini_set('error_log', $logDir . '/php-error.log');

set_exception_handler(static function (Throwable $e) use ($debug): void {
    log_exception($e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Fatal: ' . $e->getMessage() . "\n");
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    if ($debug) {
        echo '<h1>Application error</h1><pre>' . e($e->getMessage() . "\n\n" . $e->getTraceAsString()) . '</pre>';
    } else {
        echo '<h1>Something went wrong</h1><p>The error has been logged. Please try again.</p>';
    }
    exit;
});

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
