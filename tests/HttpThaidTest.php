<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ThaidService;
use GuzzleHttp\Client;

/** ThaID login against a stand-in provider. */
final class HttpThaidTest extends HttpTestCase
{
    private const PID = '1234567890121';
    private static string $key;

    public static function setUpBeforeClass(): void
    {
        self::$key = (string) tempnam(sys_get_temp_dir(), 'idp');
        openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $pem);
        file_put_contents(self::$key, $pem);
        $address = '127.0.0.1:' . (self::port() + 2);
        $_ENV['THAID_ISSUER'] = "http://{$address}";
        $quiet = [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']];
        $idp = proc_open([PHP_BINARY, '-S', $address, __DIR__ . '/thaid-idp.php'], $quiet, $pipes, null, ['IDP_KEY' => self::$key] + getenv());
        parent::setUpBeforeClass();
        self::$processes[] = $idp;
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        unlink(self::$key);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->prepare("UPDATE users SET thaid_hash = ?, thaid_last4 = '0121', must_change_password = 1 WHERE username = 'requester'")->execute([ThaidService::hashPid(self::PID)]);
    }

    /** Start a login and return the parameters sent to ThaID. @return array<string, string> */
    private function start(Client $c): array
    {
        $to = $c->get('/auth/thaid')->getHeaderLine('Location');
        self::assertStringStartsWith($_ENV['THAID_ISSUER'] . '/api/v2/oauth2/auth/?', $to);
        parse_str((string) parse_url($to, PHP_URL_QUERY), $query);
        return $query;
    }

    /** @param array<string, mixed> $claims */
    private function finish(Client $c, string $state, array $claims): string
    {
        $code = rtrim(strtr(base64_encode((string) json_encode($claims)), '+/', '-_'), '=');
        return substr($c->get('/auth/thaid/callback?' . http_build_query(['state' => $state, 'code' => $code]))->getHeaderLine('Location'), strlen(self::$base));
    }

    public function testLinkedUserLogsIn(): void
    {
        $c = $this->browser();
        self::assertStringContainsString('เข้าสู่ระบบด้วย ThaID', (string) $c->get('/login')->getBody());
        $q = $this->start($c);
        self::assertSame(['code', 'test-client', 'openid pid', self::$base . '/auth/thaid/callback'], [$q['response_type'], $q['client_id'], $q['scope'], $q['redirect_uri']]);
        self::assertSame('/dashboard', $this->finish($c, $q['state'], ['nonce' => $q['nonce'], 'pid' => self::PID]));
        self::assertSame(200, $c->get('/dashboard')->getStatusCode(), 'the initial password does not matter here');
        self::assertSame('thaid', $this->value("SELECT last_login_method FROM users WHERE username = 'requester'"));
    }

    public function testBadResponsesAreRefused(): void
    {
        $good = fn (array $q): array => ['nonce' => $q['nonce'], 'pid' => self::PID];
        $cases = [
            'other key' => ['_bad_key' => 1], 'other audience' => ['aud' => 'someone'], 'other issuer' => ['iss' => 'https://evil.test'], 'expired' => ['exp' => time() - 600],
            'no expiry' => ['exp' => null], 'other nonce' => ['nonce' => 'x'], 'no nonce' => ['nonce' => null], 'invalid pid' => ['pid' => '1234567890123'], 'no pid' => ['pid' => null],
        ];
        foreach ($cases as $name => $change) {
            $c = $this->browser();
            $q = $this->start($c);
            self::assertSame('/login', $this->finish($c, $q['state'], $change + $good($q)), $name);
            self::assertStringContainsString('ไม่สำเร็จ', (string) $c->get('/login')->getBody(), $name);
        }
        $c = $this->browser();
        $q = $this->start($c);
        self::assertSame('/login', $this->finish($c, 'wrong', $good($q)));
        self::assertSame('/login', $this->finish($c, $q['state'], $good($q)), 'the state works once');
        self::assertSame('/login', $this->finish($this->browser(), $q['state'], $good($q)), 'another browser');
    }

    public function testUnlinkedOrInactiveUserIsRefused(): void
    {
        $try = function (string $pid): string {
            $c = $this->browser();
            $q = $this->start($c);
            self::assertSame('/login', $this->finish($c, $q['state'], ['nonce' => $q['nonce'], 'pid' => $pid]));
            return (string) $c->get('/login')->getBody();
        };
        self::assertStringContainsString('ยังไม่ได้ผูก', $try('3100000000004'));
        $this->db->exec("UPDATE users SET is_active = 0 WHERE username = 'requester'");
        self::assertStringContainsString('ยังไม่ได้ผูก', $try(self::PID));
    }
}
