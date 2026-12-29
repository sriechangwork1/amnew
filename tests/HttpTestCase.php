<?php

declare(strict_types=1);

namespace Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Psr\Http\Message\ResponseInterface;

/** Drives the real application over HTTP (php -S) against the test database. */
abstract class HttpTestCase extends DatabaseTestCase
{
    /** @var resource[] */
    protected static array $processes = [];
    protected static string $base;
    protected static string $mail;

    /** Four ports per process, so test files running side by side never collide. */
    protected static function port(): int
    {
        return 20000 + getmypid() % 9000 * 4;
    }

    public static function setUpBeforeClass(): void
    {
        $port = self::port();
        self::$base = "http://127.0.0.1:{$port}";
        self::$mail = sys_get_temp_dir() . '/amnew-mail-' . getmypid();
        $env = array_map('strval', array_filter($_ENV, 'is_scalar'));
        $env = ['APP_URL' => self::$base, 'MAIL_PORT' => (string) ($port + 1)] + $env + getenv();
        $root = dirname(__DIR__);
        $quiet = [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']];
        self::$processes = [
            proc_open([PHP_BINARY, '-d', 'variables_order=EGPCS', '-S', "127.0.0.1:{$port}", '-t', $root . '/public', $root . '/public/index.php'], $quiet, $p1, $root, $env),
            proc_open([PHP_BINARY, $root . '/tests/smtp-sink.php', (string) ($port + 1), self::$mail], $quiet, $p2, $root, $env),
        ];
        foreach ([$port, $port + 1] as $wait) {
            for ($i = 0; $i < 100 && !($s = @fsockopen('127.0.0.1', $wait)); $i++) {
                usleep(50000);
            }
            fclose($s);
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$processes as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        @unlink(self::$mail);
    }

    protected function browser(): Client
    {
        return new Client(['base_uri' => self::$base, 'cookies' => new CookieJar(), 'http_errors' => false, 'allow_redirects' => false]);
    }

    protected function token(Client $c, string $page = '/password'): string
    {
        preg_match('/name="_token" value="([a-f0-9]+)"/', (string) $c->get($page)->getBody(), $m);
        return $m[1];
    }

    protected function login(string $who): Client
    {
        $c = $this->browser();
        $r = $c->post('/login', ['form_params' => ['_token' => $this->token($c, '/login'), 'username' => $who, 'password' => self::PASSWORD]]);
        self::assertSame(self::$base . '/dashboard', $r->getHeaderLine('Location'));
        return $c;
    }

    /** @param array<string, mixed> $form */
    protected function send(Client $c, string $path, array $form, ?string $file = null, string $field = 'attachment'): ResponseInterface
    {
        $parts = [['name' => '_token', 'contents' => $this->token($c)]];
        foreach ($form as $name => $value) {
            foreach ((array) $value as $v) {
                $parts[] = ['name' => is_array($value) ? "{$name}[]" : $name, 'contents' => (string) $v];
            }
        }
        if ($file !== null) {
            $parts[] = ['name' => $field, 'contents' => $file, 'filename' => 'เอกสาร.pdf'];
        }
        return $c->post($path, ['multipart' => $parts]);
    }
}
