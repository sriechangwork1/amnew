<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    /** @param array<string, mixed> $data */
    public static function render(string $template, array $data = [], string $layout = 'layouts/app'): void
    {
        $base = dirname(__DIR__, 2) . '/views/';
        $file = $base . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$template}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        $content = (string) ob_get_clean();

        if ($layout === '') {
            echo $content;
            return;
        }
        require $base . $layout . '.php';
    }
}
