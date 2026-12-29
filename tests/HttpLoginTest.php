<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;

/** Login throttling and the forced password change. */
final class HttpLoginTest extends HttpTestCase
{
    public function testLoginIsThrottledPerUser(): void
    {
        $c = $this->browser();
        $try = function (string $user, string $password) use ($c): string {
            $c->post('/login', ['form_params' => ['_token' => $this->token($c, '/login'), 'username' => $user, 'password' => $password]]);
            return (string) $c->get('/login')->getBody();
        };
        for ($i = 0; $i < 5; $i++) {
            self::assertStringContainsString('ไม่ถูกต้อง', $try('requester', 'wrong'));
        }
        self::assertStringContainsString('หลายครั้งเกินไป', $try('REQUESTER', self::PASSWORD), 'even the right password must wait');
        $this->login('officer'); // other people are not affected
        $this->db->exec('UPDATE login_attempts SET attempted_at = attempted_at - INTERVAL 16 MINUTE');
        $this->login('requester');
    }

    public function testInitialPasswordMustBeChanged(): void
    {
        $this->db->exec("UPDATE users SET must_change_password = 1 WHERE username = 'requester'");
        $c = $this->login('requester');
        self::assertSame(self::$base . '/password', $c->get('/dashboard')->getHeaderLine('Location'));
        $change = fn (string $new, string $confirm): string => $this->send($c, '/password', ['current_password' => self::PASSWORD, 'new_password' => $new, 'new_password_confirm' => $confirm])->getHeaderLine('Location');
        foreach ([[self::PASSWORD, self::PASSWORD], ['short', 'short'], ['long-enough-1', 'different-123'], ['my-requester-pw', 'my-requester-pw']] as [$new, $confirm]) {
            self::assertStringEndsWith('/password', $change($new, $confirm));
        }
        self::assertStringEndsWith('/dashboard', $change('a-better-secret-42', 'a-better-secret-42'));
        self::assertSame(200, $c->get('/dashboard')->getStatusCode());
        self::assertTrue(password_verify('a-better-secret-42', User::findByUsername('requester')->passwordHash));
    }
}
