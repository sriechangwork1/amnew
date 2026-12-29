<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<string, array<int, array{regex: string, handler: array{0: class-string, 1: string}, middleware: array<int, string>}>> */
    private array $routes = [];

    /** @param array{0: class-string, 1: string} $handler @param string[] $middleware */
    public function get(string $path, array $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    /** @param array{0: class-string, 1: string} $handler @param string[] $middleware */
    public function post(string $path, array $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);

        // CSRF protection for every state-changing request.
        if ($method !== 'GET' && $method !== 'HEAD') {
            $token = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
            if (!Csrf::verify(is_string($token) ? $token : null)) {
                abort(419, 'เซสชันหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่');
            }
        }

        $path = '/' . trim($path, '/');
        $methodAllowed = false;

        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            foreach ($route['middleware'] as $middleware) {
                Middleware::handle($middleware);
            }

            [$class, $action] = $route['handler'];
            (new $class())->$action(...array_values($params));
            return;
        }

        // Path exists for another verb?
        foreach ($this->routes as $verb => $list) {
            foreach ($list as $route) {
                if (preg_match($route['regex'], $path) === 1) {
                    $methodAllowed = true;
                }
            }
        }

        abort($methodAllowed ? 405 : 404);
    }

    /** @param array{0: class-string, 1: string} $handler @param string[] $middleware */
    private function add(string $method, string $path, array $handler, array $middleware): void
    {
        $regex = preg_replace('/\\\{(\w+)\\\}/', '(?P<$1>[^/]+)', preg_quote($path, '#'));
        $this->routes[$method][] = [
            'regex'      => '#^' . $regex . '$#',
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }
}
