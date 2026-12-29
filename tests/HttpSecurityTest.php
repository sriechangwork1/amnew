<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Router;
use ReflectionProperty;

/** CSRF, authentication and headers on every route. */
final class HttpSecurityTest extends HttpTestCase
{
    /** @return array<string, array{string}> */
    public static function postRoutes(): array
    {
        $routes = (new ReflectionProperty(Router::class, 'routes'))->getValue(App::instance()->router);
        $out = [];
        foreach ($routes['POST'] as $route) {
            $path = str_replace(['#^', '$#', '\\'], '', (string) preg_replace('/\(\?P<\w+>\[\^\/\]\+\)/', '1', $route['regex']));
            $out[$path] = [$path];
        }
        return $out;
    }

    public function testEveryPostRouteRefusesAMissingOrWrongToken(): void
    {
        $c = $this->login('officer');
        $routes = self::postRoutes();
        self::assertGreaterThan(35, count($routes));
        foreach ($routes as [$path]) {
            self::assertSame(419, $c->post($path)->getStatusCode(), $path);
            self::assertSame(419, $c->post($path, ['form_params' => ['_token' => str_repeat('0', 64)]])->getStatusCode(), $path);
        }
        self::assertSame(1, (int) $this->value('SELECT COUNT(*) FROM leave_staff'), 'nothing changed');
    }

    public function testEveryGetRouteNeedsLogin(): void
    {
        $routes = (new ReflectionProperty(Router::class, 'routes'))->getValue(App::instance()->router);
        $c = $this->browser();
        foreach (['GET', 'POST'] as $verb) {
            foreach ($routes[$verb] as $route) {
                self::assertNotSame([], $route['middleware'], $route['regex']);
                self::assertContains($route['middleware'][0], ['auth', 'auth_any', 'guest'], $route['regex']);
            }
        }
        foreach (['/', '/leave/register', '/leave/requests/1', '/documents/1', '/settings/holidays'] as $path) {
            self::assertSame(self::$base . '/login', $c->get($path)->getHeaderLine('Location'), $path);
        }
    }

    public function testSecurityHeadersAndCookie(): void
    {
        $r = $this->browser()->get('/login');
        self::assertStringContainsString("script-src 'self' https://cdn.jsdelivr.net", $r->getHeaderLine('Content-Security-Policy'));
        self::assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $r->getHeaderLine('Content-Security-Policy'));
        self::assertMatchesRegularExpression('/HttpOnly; SameSite=Lax/i', $r->getHeaderLine('Set-Cookie'));
        self::assertSame(0, preg_match('/<script(?![^>]*\bsrc=)|\son\w+=/i', (string) $this->login('officer')->get('/dashboard')->getBody()), 'inline script found');
    }
}
