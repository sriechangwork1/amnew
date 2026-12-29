<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use App\Services\ThaidService;
use GuzzleHttp\Client;

/** Account management by the system officer. */
final class HttpUserTest extends HttpTestCase
{
    private const NEW = ['username' => 'New.User', 'full_name' => '<b>ทดสอบ</b> ใหม่', 'department' => 'กลุ่มใหม่', 'position' => '', 'email' => 'new@example.test', 'role' => 'requester', 'pid' => '', 'is_active' => '1', 'password_login' => '1'];

    /** @param array<string, mixed> $change @return array<string, mixed> */
    private function form(string $name, array $change = []): array
    {
        $u = User::find($this->u[$name]->id);
        return $change + ['username' => $u->username, 'full_name' => $u->fullName, 'department' => $u->department, 'position' => $u->position, 'email' => $u->email, 'role' => $u->role, 'is_active' => '1', 'password_login' => '1'];
    }

    private function path(string $name, string $suffix = ''): string
    {
        return "/settings/users/{$this->u[$name]->id}{$suffix}";
    }

    private function tryLogin(string $user, string $password): Client
    {
        $c = $this->browser();
        $c->post('/login', ['form_params' => ['_token' => $this->token($c, '/login'), 'username' => $user, 'password' => $password]]);
        return $c;
    }

    public function testCreateUserWithTemporaryPassword(): void
    {
        $c = $this->login('officer');
        $edit = substr($this->send($c, '/settings/users', self::NEW)->getHeaderLine('Location'), strlen(self::$base));
        $page = (string) $c->get($edit)->getBody();
        self::assertSame(1, preg_match('/user-select-all">([A-Za-z0-9]{12})</', $page, $m));
        self::assertStringNotContainsString('<b>ทดสอบ', $page);
        self::assertStringNotContainsString($m[1], (string) $c->get($edit)->getBody(), 'shown once');
        self::assertStringEndsWith('/password', $this->tryLogin('new.user', $m[1])->get('/dashboard')->getHeaderLine('Location'));
        self::assertSame('created', $this->value('SELECT action FROM user_logs'));

        self::assertStringEndsWith('/create', $this->send($c, '/settings/users', self::NEW)->getHeaderLine('Location'));
        self::assertStringContainsString('มีชื่อผู้ใช้นี้แล้ว', (string) $c->get('/settings/users/create')->getBody());
        $this->send($c, '/settings/users', ['username' => 'a b', 'email' => 'x', 'role' => 'admin'] + self::NEW);
        self::assertSame(3, substr_count((string) $c->get('/settings/users/create')->getBody(), 'invalid-feedback'));
        self::assertSame(8, (int) $this->value('SELECT COUNT(*) FROM users'));
    }

    public function testThaidLinkIsHashedAndUnique(): void
    {
        $c = $this->login('officer');
        $this->send($c, $this->path('requester'), $this->form('requester', ['pid' => '1-2345-67890-12-1']));
        $u = User::find($this->u['requester']->id);
        self::assertSame([ThaidService::hashPid('1234567890121'), '0121'], [$u->thaidHash, $u->thaidLast4]);
        self::assertStringNotContainsString('1234567890121', (string) json_encode($this->db->query('SELECT * FROM users')->fetchAll()));

        foreach (['1234567890121' => 'ผูกกับบัญชี requester', '1234567890123' => 'ไม่ถูกต้อง'] as $pid => $message) {
            $this->send($c, $this->path('other'), $this->form('other', ['pid' => $pid]));
            $page = (string) $c->get($this->path('other', '/edit'))->getBody();
            self::assertStringContainsString($message, $page);
            self::assertStringNotContainsString((string) $pid, $page);
        }
        // ThaID only, then unlink is refused because nothing would be left to log in with
        $only = array_diff_key($this->form('requester'), ['password_login' => 1]);
        $this->send($c, $this->path('requester'), $only);
        self::assertFalse(User::find($u->id)->hasPassword());
        self::assertSame(303, $this->tryLogin('requester', '')->get('/dashboard')->getStatusCode());
        self::assertSame(303, $this->tryLogin('requester', self::PASSWORD)->get('/dashboard')->getStatusCode());
        $this->send($c, $this->path('requester'), $only + ['unlink_thaid' => '1']);
        self::assertNotNull(User::find($u->id)->thaidHash);
        $this->send($c, $this->path('requester'), $this->form('requester', ['unlink_thaid' => '1']));
        self::assertNull(User::find($u->id)->thaidHash);
        self::assertTrue(User::find($u->id)->hasPassword());
    }

    public function testResetAndDeactivationEndSessions(): void
    {
        $c = $this->login('officer');
        $victim = $this->login('requester');
        $this->send($c, $this->path('requester', '/password'), []);
        self::assertStringEndsWith('/login', $victim->get('/dashboard')->getHeaderLine('Location'));
        preg_match('/user-select-all">(\w{12})</', (string) $c->get($this->path('requester', '/edit'))->getBody(), $m);
        self::assertStringEndsWith('/password', $this->tryLogin('requester', $m[1])->get('/dashboard')->getHeaderLine('Location'));

        $other = $this->login('other');
        $this->send($c, $this->path('other'), array_diff_key($this->form('other'), ['is_active' => 1]));
        self::assertStringEndsWith('/login', $other->get('/dashboard')->getHeaderLine('Location'));
        self::assertStringEndsWith('/login', $this->tryLogin('other', self::PASSWORD)->get('/dashboard')->getHeaderLine('Location'));
    }

    public function testOfficerCannotLockThemselvesOut(): void
    {
        $c = $this->login('officer');
        foreach ([['role' => 'requester'], ['is_active' => null], ['password_login' => null]] as $change) {
            $this->send($c, $this->path('officer'), array_filter($this->form('officer', $change), static fn ($v) => $v !== null));
        }
        $this->send($c, $this->path('officer', '/password'), []);
        $me = User::find($this->u['officer']->id);
        self::assertSame(['officer', true, true], [$me->role, $me->active, password_verify(self::PASSWORD, $me->passwordHash)]);
        $this->send($c, $this->path('officer'), $this->form('officer', ['pid' => '1234567890121', 'full_name' => 'ชื่อใหม่']));
        self::assertSame(200, $c->get('/settings/users')->getStatusCode(), 'own change keeps the session');
    }

    public function testOnlyOfficersManageUsers(): void
    {
        $c = $this->login('requester');
        foreach (['/settings/users', '/settings/users/create', $this->path('other', '/edit')] as $path) {
            self::assertSame(403, $c->get($path)->getStatusCode(), $path);
        }
        foreach ([['/settings/users', self::NEW], [$this->path('requester'), $this->form('requester', ['role' => 'officer'])], [$this->path('officer', '/password'), []]] as [$path, $form]) {
            self::assertSame(403, $this->send($c, $path, $form)->getStatusCode(), $path);
        }
        self::assertSame('requester', User::find($this->u['requester']->id)->role);
        self::assertSame(404, $this->login('officer')->get('/settings/users/999999/edit')->getStatusCode());
    }
}
