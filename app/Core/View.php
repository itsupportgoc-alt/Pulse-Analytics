<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Minimal view renderer: a page template inside a layout.
 */
final class View
{
    /** @param array<string,mixed> $data */
    public static function render(string $template, array $data = [], string $layout = 'app'): void
    {
        $GLOBALS['view_data'] = $data;
        $content = self::capture($template, $data);
        $layoutFile = BASE_PATH . '/app/Views/layouts/' . $layout . '.php';
        if (!is_file($layoutFile)) {
            throw new \RuntimeException('Layout not found: ' . $layout);
        }
        extract($data, EXTR_SKIP);
        $content = $content;
        include $layoutFile;
    }

    public static function partial(string $name, array $data = []): void
    {
        $file = BASE_PATH . '/app/Views/partials/' . $name . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Partial not found: ' . $name);
        }
        extract($data, EXTR_SKIP);
        include $file;
    }

    public static function capture(string $template, array $data = []): string
    {
        $file = BASE_PATH . '/app/Views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $template);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    public static function json(mixed $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
