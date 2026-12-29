<?php

declare(strict_types=1);

namespace App\Core;

use Dotenv\Dotenv;
use Throwable;

final class App
{
    private static ?self $instance = null;

    /** @param array<string, array<string, mixed>> $config */
    private function __construct(
        public readonly string $basePath,
        private readonly array $config,
        public readonly Router $router,
    ) {
    }

    /** @param bool $console  true for bin/ scripts and tests: no session, no HTML error page */
    public static function boot(string $basePath, bool $console = false): self
    {
        if (is_file($basePath . '/.env')) {
            Dotenv::createImmutable($basePath)->safeLoad();
        }

        $config = [
            'app'      => require $basePath . '/config/app.php',
            'database' => require $basePath . '/config/database.php',
            'mail'     => require $basePath . '/config/mail.php',
            'documents' => require $basePath . '/config/documents.php',
            'leave'    => require $basePath . '/config/leave.php',
            'modules'  => require $basePath . '/config/modules.php',
            'periods'  => require $basePath . '/config/periods.php',
            'thaid'    => require $basePath . '/config/thaid.php',
            'zoom'     => require $basePath . '/config/zoom.php',
        ];

        date_default_timezone_set($config['app']['timezone']);

        $debug = (bool) $config['app']['debug'];
        error_reporting(E_ALL);
        ini_set('display_errors', $debug || $console ? '1' : '0');
        ini_set('log_errors', '1');
        ini_set('error_log', $basePath . '/storage/logs/app.log');

        require_once __DIR__ . '/helpers.php';

        if (!$console) {
            Session::start($config['app']['session']);
        }

        $router = new Router();
        $app = new self($basePath, $config, $router);
        self::$instance = $app;

        require $basePath . '/config/routes.php';
        if ($console) {
            return $app;
        }

        set_exception_handler(static function (Throwable $e) use ($debug, $basePath): void {
            error_log(sprintf('[%s] %s in %s:%d', date('c'), $e->getMessage(), $e->getFile(), $e->getLine()));
            http_response_code(500);
            if ($debug) {
                echo '<pre>' . e((string) $e) . '</pre>';
            } else {
                View::render('errors/500', [], 'layouts/plain');
            }
        });

        return $app;
    }

    /** Only the CDNs referenced by the layouts are allowed; inline scripts are blocked. */
    private static function sendSecurityHeaders(): void
    {
        header_remove('X-Powered-By');
        header('Content-Security-Policy: ' . implode('; ', [
            "default-src 'self'",
            "script-src 'self' https://cdn.jsdelivr.net https://cdn.tailwindcss.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
            "font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com",
            "img-src 'self' data:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]));
        header('Cache-Control: private, no-store');
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            throw new \RuntimeException('Application has not been booted.');
        }
        return self::$instance;
    }

    /** Dot-notation config lookup, e.g. config('database.host'). */
    public static function config(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = self::instance()->config;
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    public function run(): void
    {
        self::sendSecurityHeaders();

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = (string) parse_url((string) config('app.url', ''), PHP_URL_PATH);
        if ($base !== '' && $base !== '/' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }
        $this->router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
    }
}
