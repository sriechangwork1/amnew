<?php

declare(strict_types=1);

namespace Tests;

use App\Models\LeaveRequest;
use Psr\Http\Message\ResponseInterface;

/** Forms, uploads, documents, email and settings through the browser path. */
final class HttpWorkflowTest extends HttpTestCase
{
    public function testLeaveFromFormToEmail(): void
    {
        $c = $this->login('requester');
        $form = [
            'leave_type' => 'personal', 'start_date' => '2027-02-01', 'end_date' => '2027-02-02', 'reason' => '<script>alert(1)</script>',
            'days' => '99', 'phone' => '081-000-0000',
        ];
        self::assertStringEndsWith('/create', $this->send($c, '/leave/requests', ['reason' => ''] + $form)->getHeaderLine('Location'));
        self::assertStringContainsString('กรุณากรอกข้อมูล', (string) $c->get('/leave/requests/create')->getBody());
        self::assertStringEndsWith('/create', $this->send($c, '/leave/requests', $form, '<?php echo 1;')->getHeaderLine('Location'));
        self::assertStringContainsString('รองรับเฉพาะไฟล์', (string) $c->get('/leave/requests/create')->getBody());
        self::assertStringEndsWith('/create', $this->send($c, '/leave/requests', $form, '%PDF-1.4' . str_repeat('x', 5 * 1024 * 1024))->getHeaderLine('Location'));
        self::assertSame(0, (int) $this->value('SELECT COUNT(*) FROM leave_requests'));

        $pdf = "%PDF-1.4\nhttp\n%%EOF";
        $location = $this->send($c, '/leave/requests', $form, $pdf)->getHeaderLine('Location');
        self::assertMatchesRegularExpression('#/leave/requests/\d+$#', $location);
        $id = (int) basename($location);
        self::assertSame('2.0', (string) LeaveRequest::find($id)['days'], 'days are never taken from the client');
        $page = (string) $c->get("/leave/requests/{$id}")->getBody();
        self::assertStringNotContainsString('<script>alert(1)', $page);
        self::assertStringContainsString('&lt;script&gt;alert(1)', $page);

        $doc = (int) $this->value("SELECT id FROM documents WHERE kind = 'attachment'");
        $r = $c->get("/documents/{$doc}");
        self::assertSame($pdf, (string) $r->getBody());
        self::assertStringContainsString("filename*=UTF-8''" . rawurlencode('เอกสาร.pdf'), $r->getHeaderLine('Content-Disposition'));
        self::assertStringStartsWith('inline', $c->get("/documents/{$doc}/preview")->getHeaderLine('Content-Disposition'));
        self::assertSame(404, $this->login('other')->get("/documents/{$doc}")->getStatusCode());
        self::assertSame(1, (int) $this->value("SELECT COUNT(*) FROM document_logs WHERE action = 'downloaded'"));

        self::assertSame(404, $this->login('other')->get("/leave/requests/{$id}")->getStatusCode());
        foreach (['officer', 'reviewer'] as $who) {
            $this->send($this->login($who), "/leave/requests/{$id}/decide", ['decision' => 'approve']);
        }
        self::assertSame('reviewed', LeaveRequest::find($id)['status']);
        self::assertFileDoesNotExist(self::$mail, 'no email before the final result');

        // Bulk approval: one allowed, one that belongs to another approver, one unknown.
        $foreign = $this->foreignRequest();
        $this->send($this->login('director'), '/leave/grant', ['decision' => 'approve', 'remark' => 'อนุญาต', 'ids' => [$id, $foreign, 999999]]);
        self::assertSame(['approved', 'reviewed'], [LeaveRequest::find($id)['status'], LeaveRequest::find($foreign)['status']]);
        $mail = (string) file_get_contents(self::$mail);
        self::assertStringContainsString('requester@example.test', $mail);
        self::assertStringContainsString('อนุมัติ', mb_decode_mimeheader((string) preg_replace('/.*?^(Subject: .*?)^\S.*/ms', '$1', $mail)));
        self::assertSame(1, substr_count($mail, '====='));

        $row = static fn (ResponseInterface $r): string => (string) $r->getBody();
        $officer = $this->login('officer');
        self::assertStringStartsWith('PK', $row($officer->get('/leave/register.xlsx')));
        self::assertStringStartsWith('%PDF', $row($officer->get('/leave/stats.pdf')));
        self::assertStringContainsString('ลา 1 คน', $row($officer->get('/leave/by-date?date=2027-02-02')));
    }

    private function foreignRequest(): int
    {
        $id = LeaveRequest::insert([
            'user_id' => $this->u['school']->id, 'leave_type' => 'sick', 'start_date' => '2027-02-01', 'end_date' => '2027-02-01', 'days' => 1,
            'approver_id' => $this->u['deputy']->id,
        ]);
        $this->db->exec("UPDATE leave_requests SET status = 'reviewed' WHERE id = {$id}");
        return $id;
    }

    public function testTravelXssAndUpload(): void
    {
        $c = $this->login('requester');
        $location = $this->send($c, '/travel/requests', [
            'subject' => '<script>alert(2)</script>', 'destination' => 'กรุงเทพฯ', 'dates' => [date('Y-m-d', strtotime('+3 days'))],
        ], "%PDF-1.4\nx")->getHeaderLine('Location');
        self::assertMatchesRegularExpression('#/travel/requests/\d+$#', $location);
        foreach ([$location, '/travel/requests'] as $path) {
            $page = (string) $c->get($path)->getBody();
            self::assertStringNotContainsString('<script>alert(2)', $page);
            self::assertStringContainsString('&lt;script&gt;alert(2)', $page);
        }
    }

    public function testSettingsForms(): void
    {
        $c = $this->login('officer');
        $this->send($c, '/settings/holidays', ['holidays' => "1/2/2570, วันหยุดทดสอบ"]);
        self::assertSame('{"days":4}', (string) $c->get('/leave/requests/days?start=2027-02-01&end=2027-02-05')->getBody());
        $this->send($c, '/settings/budget-years', ['fiscal_year' => 2570, 'start_date' => '2026-10-01', 'end_date' => '2027-09-30', 'is_current' => 'on']);
        self::assertSame(2570, (int) $this->value('SELECT fiscal_year FROM budget_years WHERE is_current = 1'));
        $this->send($c, '/leave/settings/delegates', ['members' => [$this->u['deputy']->id, 999999]]);
        self::assertSame(1, (int) $this->value('SELECT COUNT(*) FROM leave_delegates'));
        $id = $this->u['requester']->id;
        $c->post('/leave/settings/balances', ['form_params' => ['_token' => $this->token($c), 'fy' => 2570, 'carried' => [$id => '7.5'], 'annual' => [$id => '10']]]);
        self::assertSame('7.5', (string) $this->value('SELECT vacation_carried FROM leave_balances'));
        $c->post('/leave/settings/assign', ['form_params' => ['_token' => $this->token($c), 'reviewer' => [$id => (string) $id], 'approver' => [$id => (string) $this->u['deputy']->id]]]);
        self::assertNull($this->value("SELECT reviewer_id FROM leave_assignments WHERE user_id = {$id}"), 'nobody reviews themselves');
        $this->send($c, '/leave/settings/school-approvers', ['user_id' => $id, 'approver_id' => $this->u['deputy']->id, 'school_name' => 'โรงเรียนใหม่']);
        self::assertSame(2, (int) $this->value('SELECT COUNT(*) FROM leave_school_approvers'));
        self::assertSame(403, $this->login('other')->get('/leave/settings/staff')->getStatusCode());
    }
}
