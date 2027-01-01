<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ZoomService;
use GuzzleHttp\Client;

/** Zoom bookings against a stand-in for the Zoom API. */
final class HttpZoomTest extends HttpTestCase
{
    private static string $log;

    public static function setUpBeforeClass(): void
    {
        $port = self::port() + 2;
        self::$log = sys_get_temp_dir() . '/amnew-zoom-' . getmypid();
        $_ENV = ['ZOOM_ENABLED' => 'true', 'ZOOM_HOST_KEY' => 'true', 'ZOOM_OAUTH_URL' => "http://127.0.0.1:{$port}", 'ZOOM_API_URL' => "http://127.0.0.1:{$port}/v2"] + $_ENV;
        parent::setUpBeforeClass();
        $quiet = [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']];
        self::$processes[] = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/zoom-api.php'], $quiet, $p, __DIR__, ['ZOOM_LOG' => self::$log] + getenv());
        for ($i = 0; $i < 100 && !($s = @fsockopen('127.0.0.1', $port)); $i++) {
            usleep(50000);
        }
        fclose($s);
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([self::$log, self::$log . '.down', self::$log . '.started', self::$mail] as $file) {
            @unlink($file);
        }
        $this->db->exec("INSERT INTO zoom_accounts (id, name, host_email) VALUES (1, 'บัญชี 1', 'host1@example.test')");
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        @unlink(self::$log);
        @unlink(self::$log . '.down');
        @unlink(self::$log . '.started');
    }

    /** @param array<string, string> $more */
    private function book(Client $c, array $more = []): string
    {
        return basename($this->send($c, '/zoom', $more + ['topic' => 'ประชุม <b>ทดสอบ</b>', 'purpose' => 'ประชุม', 'organization' => 'โรงเรียนทดสอบ', 'phone' => '000-000-0000',
            'line_id' => 'demo', 'date' => '2030-01-07', 'period' => 'morning'])->getHeaderLine('Location'));
    }

    /** @return array<int, array{0: string, 1: string, 2: ?array}> */
    private function calls(): array
    {
        return is_file(self::$log) ? array_map(static fn (string $l): array => json_decode($l, true), file(self::$log)) : [];
    }

    private function mail(): string
    {
        $raw = is_file(self::$mail) ? (string) file_get_contents(self::$mail) : '';
        return $raw . implode('', array_map(base64_decode(...), preg_match_all('/^(?:[A-Za-z0-9+\/=]{4,}\r?\n)+/m', $raw, $m) ? $m[0] : []));
    }

    public function testAccountsAreSharedOutWithoutOverlap(): void
    {
        $this->db->exec("INSERT INTO zoom_accounts (id, name) VALUES (2, 'บัญชี 2'), (3, 'บัญชีปิด')");
        $this->db->exec('UPDATE zoom_accounts SET is_active = 0 WHERE id = 3');
        $c = $this->login('requester');
        $account = fn (string $id): int => (int) $this->value('SELECT account_id FROM zoom_bookings WHERE id = ' . (int) $id);
        self::assertSame(1, $account($first = $this->book($c)));
        self::assertSame(2, $account($this->book($c)), 'second account takes the overlap');
        self::assertSame('create', $this->book($c), 'both are busy');
        self::assertSame(1, $account($this->book($c, ['period' => 'afternoon'])));
        self::assertSame(2, $account($this->book($c, ['period' => 'custom', 'start' => '12:00', 'end' => '13:00'])), 'touching times do not overlap; the less used account is first');
        self::assertSame('create', $this->book($c, ['date' => '2020-01-07']));
        self::assertSame('create', $this->book($c, ['purpose' => 'ไม่มีในรายการ', 'date' => '2030-01-08']));
        $this->send($c, "/zoom/{$first}/cancel", []);
        self::assertSame(1, $account($this->book($c)), 'a cancelled slot is free again');
        self::assertStringContainsString('08.30–12.00 น.', (string) $c->get('/zoom/schedule?date=2030-01-07')->getBody());
    }

    public function testChoosingAndChangingTheAccount(): void
    {
        $this->db->exec("INSERT INTO zoom_accounts (id, name) VALUES (2, 'บัญชี 2'), (3, 'บัญชี 3')");
        $c = $this->login('requester');
        $officer = $this->login('officer');
        $account = fn (string $id): int => (int) $this->value('SELECT account_id FROM zoom_bookings WHERE id = ' . (int) $id);
        self::assertSame(2, $account($id = $this->book($c, ['account_id' => '2'])));
        self::assertSame('create', $this->book($c, ['account_id' => '2']));
        $page = (string) $c->get('/zoom/create')->getBody();
        self::assertStringContainsString('บัญชีที่ว่าง: บัญชี 1, บัญชี 3', $page);
        self::assertSame('create', $this->book($c, ['account_id' => '99']));
        $this->book($c, ['account_id' => '3']);

        self::assertSame(403, $this->send($c, "/zoom/{$id}/account", ['account_id' => 1])->getStatusCode());
        $this->send($officer, "/zoom/{$id}/account", ['account_id' => 3]);
        self::assertSame(2, $account($id), 'account 3 is busy');
        $this->send($officer, "/zoom/{$id}/account", ['account_id' => 1]);
        self::assertSame(1, $account($id));
        $this->send($officer, "/zoom/{$id}/approve", []);
        $this->send($officer, "/zoom/{$id}/account", ['account_id' => 2]);
        self::assertSame(1, $account($id), 'the meeting already exists on account 1');
    }

    public function testApprovalCreatesAndCancelDeletesTheMeeting(): void
    {
        $owner = $this->login('requester');
        $officer = $this->login('officer');
        $id = $this->book($owner);
        self::assertSame(403, $this->send($owner, "/zoom/{$id}/approve", [])->getStatusCode());
        $this->send($officer, "/zoom/{$id}/approve", []);
        [$method, $path, $body] = $this->calls()[0];
        self::assertSame(['POST', '/v2/users/host1@example.test/meetings'], [$method, $path]);
        self::assertSame(['2030-01-07T08:30:00', 'Asia/Bangkok', 210], [$body['start_time'], $body['timezone'], $body['duration']]);
        self::assertSame(['waiting_room' => false, 'join_before_host' => true], $body['settings']);

        $page = (string) $owner->get("/zoom/{$id}")->getBody();
        self::assertStringContainsString('https://zoom.us/j/98765432101?pwd=abc', $page);
        self::assertStringContainsString('&lt;b&gt;ทดสอบ', $page);
        self::assertStringNotContainsString('zak=', $page);
        self::assertStringContainsString('98765432101', $this->mail());
        self::assertStringNotContainsString('SECRET', $this->mail() . json_encode($this->db->query('SELECT * FROM zoom_bookings')->fetchAll()));

        $other = $this->login('other');
        self::assertSame(404, $other->get("/zoom/{$id}")->getStatusCode());
        self::assertStringNotContainsString('zoom.us/j', (string) $other->get('/zoom/schedule?date=2030-01-07')->getBody() . $other->get('/zoom')->getBody());
        $this->send($other, "/zoom/{$id}/cancel", []);
        $this->send($officer, "/zoom/{$id}/meeting", []);
        self::assertSame(['POST', 'PATCH'], array_column($this->calls(), 0), 'no second meeting');
        $this->send($officer, "/zoom/{$id}/link", ['join_url' => 'https://zoom.us/j/11111111111']);
        self::assertSame('98765432101', $this->value('SELECT meeting_id FROM zoom_bookings'), 'an automatic link is not overwritten');

        $this->send($owner, "/zoom/{$id}/cancel", []);
        self::assertSame(['DELETE', '/v2/meetings/98765432101', null], $this->calls()[2]);
        self::assertSame('cancelled', $this->value('SELECT status FROM zoom_bookings'));
    }

    public function testHostKeyIsIssuedAtApproval(): void
    {
        $c = $this->login('requester');
        $officer = $this->login('officer');
        $key = fn (string $id): ?string => $this->value('SELECT host_key FROM zoom_bookings WHERE id = ' . (int) $id);
        $approve = function (array $more) use ($c, $officer): string {
            $this->send($officer, '/zoom/' . ($id = $this->book($c, $more)) . '/approve', []);
            return $id;
        };
        $keys = fn (): array => array_values(array_filter($this->calls(), static fn (array $call): bool => $call[0] === 'PATCH'));

        $a = $approve([]);
        $first = (string) $key($a);
        self::assertMatchesRegularExpression('/^\d{6}$/', $first);
        self::assertSame([['PATCH', '/v2/users/host1@example.test', ['host_key' => $first]]], $keys());
        self::assertStringContainsString($first, (string) $c->get("/zoom/{$a}")->getBody());
        self::assertStringNotContainsString($first, (string) $c->get('/zoom')->getBody() . $this->mail());

        $b = $approve(['date' => '2030-01-08']);
        self::assertSame($first, $key($b), 'the first booker still needs this key');
        self::assertCount(1, $keys());
        $this->send($c, "/zoom/{$a}/host-key", []);
        self::assertCount(1, $keys(), 'a booker cannot replace a key others use');
        $this->send($officer, "/zoom/{$b}/host-key", []);
        self::assertNotSame($first, $key($a));
        self::assertSame([$key($a), $key($a)], [$key($b), $keys()[1][2]['host_key']], 'everybody waiting gets the new key');

        $current = $key($a);
        touch(self::$log . '.started');
        $this->send($officer, "/zoom/{$a}/host-key", []);
        self::assertSame($current, $key($a), 'a running meeting keeps its key');
        $this->send($c, "/zoom/{$a}/cancel", []);
        $this->send($c, "/zoom/{$b}/cancel", []);
        self::assertSame($current, $key($approve(['date' => '2030-01-09'])), 'cannot change now, so the key in Zoom is used');
        $this->db->exec("UPDATE zoom_bookings SET status = 'cancelled'");
        unlink(self::$log . '.started');
        self::assertNotSame($current, $key($approve(['date' => '2030-01-10'])), 'nobody waits: a fresh key');
    }

    public function testMeetingStandsWhenTheKeyCannotBeSet(): void
    {
        touch(self::$log . '.started');
        $c = $this->login('requester');
        $id = $this->book($c);
        $this->send($this->login('officer'), "/zoom/{$id}/approve", []);
        self::assertNotNull($this->value('SELECT join_url FROM zoom_bookings'));
        self::assertNull($this->value('SELECT host_key FROM zoom_bookings'));
        self::assertStringContainsString('zoom.us/j/98765432101', $this->mail());
        self::assertStringContainsString('ขอรับ Host Key', (string) $c->get("/zoom/{$id}")->getBody());
        self::assertSame(404, $this->login('other')->get("/zoom/{$id}")->getStatusCode());
        unlink(self::$log . '.started');
        $this->send($c, "/zoom/{$id}/host-key", []);
        self::assertNotNull($this->value('SELECT host_key FROM zoom_bookings'));
    }

    public function testZoomFailureThenRetryOrPaste(): void
    {
        touch(self::$log . '.down');
        $officer = $this->login('officer');
        $id = $this->book($owner = $this->login('requester'));
        $this->send($officer, "/zoom/{$id}/approve", []);
        self::assertSame('approved', $this->value('SELECT status FROM zoom_bookings'));
        self::assertStringContainsString('does not contain scopes', (string) $officer->get("/zoom/{$id}")->getBody());
        self::assertStringNotContainsString('does not contain scopes', (string) $owner->get("/zoom/{$id}")->getBody());
        self::assertSame('', $this->mail(), 'nothing to send before there is a link');
        self::assertStringContainsString('ใส่ลิงก์ Zoom', (string) $officer->get('/dashboard')->getBody());

        $this->send($officer, "/zoom/{$id}/link", ['join_url' => 'https://example.com/j/12345678901']);
        self::assertNull($this->value('SELECT join_url FROM zoom_bookings'));
        $this->send($officer, "/zoom/{$id}/link", ['join_url' => 'https://us02web.zoom.us/j/12345678901?pwd=x', 'passcode' => 'p1']);
        self::assertSame('12345678901', $this->value('SELECT meeting_id FROM zoom_bookings'));
        self::assertStringContainsString('us02web.zoom.us/j/12345678901', $this->mail());
        $calls = count($this->calls());
        $this->send($officer, "/zoom/{$id}/cancel", []);
        self::assertCount($calls, $this->calls(), 'a pasted meeting is not deleted through the API');

        $id = $this->book($owner, ['date' => '2030-01-08']);
        $this->send($officer, "/zoom/{$id}/approve", []);
        unlink(self::$log . '.down');
        $this->send($officer, "/zoom/{$id}/meeting", []);
        self::assertSame(1, (int) $this->value("SELECT is_auto FROM zoom_bookings WHERE id = {$id}"));
    }

    public function testRejectAndDisabledAccount(): void
    {
        $officer = $this->login('officer');
        $id = $this->book($c = $this->login('requester'));
        $this->send($officer, "/zoom/{$id}/reject", ['remark' => ' ']);
        self::assertSame('pending', $this->value('SELECT status FROM zoom_bookings'), 'a reason is required');
        $this->send($officer, "/zoom/{$id}/reject", ['remark' => 'ไม่ว่าง']);
        self::assertSame('rejected', $this->value('SELECT status FROM zoom_bookings'));
        $id = $this->book($c);
        $this->send($officer, '/zoom/settings/accounts/1/toggle', []);
        $this->send($officer, "/zoom/{$id}/approve", []);
        self::assertSame('pending', $this->value("SELECT status FROM zoom_bookings WHERE id = {$id}"));
        $this->send($officer, '/zoom/settings/accounts', ['name' => 'บัญชี 2', 'host_email' => '']);
        $this->send($officer, '/zoom/settings/accounts', ['name' => 'บัญชี 2', 'host_email' => '']);
        self::assertSame(2, (int) $this->value('SELECT COUNT(*) FROM zoom_accounts'));
        $this->send($officer, "/zoom/{$id}/approve", []);
        self::assertSame('บัญชี 2', $this->value("SELECT a.name FROM zoom_bookings b JOIN zoom_accounts a ON a.id = b.account_id WHERE b.id = {$id}"), 'moved to the open account');
        self::assertSame([], $this->calls(), 'no host email: the officer pastes the link');
        self::assertSame(403, $c->get('/zoom/settings')->getStatusCode());
        $page = (string) $officer->get('/zoom/settings')->getBody();
        self::assertStringNotContainsString('test-secret', $page);
        $this->send($officer, '/zoom/settings/test', []);
        self::assertStringContainsString('เชื่อมต่อ Zoom ได้', (string) $officer->get('/zoom/settings')->getBody());
    }

    public function testOnlyJoinLinksAreAccepted(): void
    {
        foreach (['https://zoom.us/j/123456789', 'https://us02web.zoom.us/j/123?pwd=a.1', 'https://zoom.us/my/office'] as $good) {
            self::assertNull(ZoomService::linkError($good), $good);
        }
        foreach (['http://zoom.us/j/1', 'https://evilzoom.us/j/1', 'https://zoom.us.example.com/j/1', 'https://a@zoom.us/j/1', 'https://zoom.us/s/1', 'https://zoom.us/j/1?zak=x', 'javascript:alert(1)', ''] as $bad) {
            self::assertNotNull(ZoomService::linkError($bad), $bad);
        }
    }
}
