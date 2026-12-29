<?php

declare(strict_types=1);

namespace Tests;

use App\Models\BudgetYear;
use App\Models\Holiday;
use App\Models\LeaveAdmin;
use App\Models\LeaveRequest;
use App\Models\PendingWork;
use App\Services\LeaveService;

/** 2027-02-01 is a Monday. */
final class LeaveServiceTest extends DatabaseTestCase
{
    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function input(array $over = []): array
    {
        return $over + [
            'leave_type' => 'sick', 'written_at' => null, 'reason' => 'ทดสอบ', 'start_date' => '2027-02-01', 'end_date' => '2027-02-05',
            'last_leave_start' => null, 'last_leave_end' => null, 'address' => null, 'phone' => null, 'skip_reviewer' => false,
            'approver_override' => null, 'handover_id' => null, 'attachment' => null,
        ];
    }

    /** @param array<string, mixed> $over */
    private function file(array $over = [], string $who = 'requester'): array
    {
        return (new LeaveService())->create($this->input($over), $this->u[$who]);
    }

    /** @param array<string, mixed> $over */
    private function approved(array $over = []): int
    {
        $r = $this->file($over);
        $this->assertOk($r);
        $this->approve($r['id']);
        return $r['id'];
    }

    private function approve(int $id): void
    {
        foreach (['officer', 'reviewer', 'director'] as $who) {
            $this->assertOk((new LeaveService())->decide($id, 'approve', $this->u[$who], 'เห็นควร'));
        }
    }

    private function cancel(int $ref, string $start, string $end, string $who = 'requester'): array
    {
        return (new LeaveService())->requestCancellation([
            'ref_leave_id' => $ref, 'start_date' => $start, 'end_date' => $end, 'reason' => null, 'written_at' => null,
            'skip_reviewer' => false, 'approver_override' => null,
        ], $this->u[$who]);
    }

    private function statusOf(int $id): string
    {
        return LeaveRequest::find($id)['status'];
    }

    public function testFullChainStoresDocumentsAndLogs(): void
    {
        $r = $this->file(['attachment' => $this->pdfFile()]);
        $this->assertOk($r);
        $this->assertSame('5.0', (string) LeaveRequest::find($r['id'])['days']);
        $s = new LeaveService();
        $this->assertOk($s->decide($r['id'], 'approve', $this->u['officer'], 'ตรวจแล้ว'));
        $this->assertSame('checked', $this->statusOf($r['id']));
        $this->assertOk($s->decide($r['id'], 'approve', $this->u['reviewer'], null));
        $this->assertSame('reviewed', $this->statusOf($r['id']));
        $this->assertOk($s->decide($r['id'], 'approve', $this->u['director'], 'อนุญาต'));
        $req = LeaveRequest::find($r['id']);
        $this->assertSame(['approved', 'อนุญาต'], [$req['status'], $req['order_text']]);
        $this->assertNotNull($req['decided_at']);
        $this->assertSame(['created', 'forwarded', 'forwarded', 'approved'], array_column(LeaveRequest::logs($r['id']), 'action'));
        $kinds = $this->db->query("SELECT kind FROM documents WHERE module = 'leave' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(['attachment', 'form_pdf', 'form_pdf', 'order_pdf'], $kinds);
    }

    public function testEachStageAcceptsOnlyItsOwnActor(): void
    {
        $id = $this->file()['id'];
        $s = new LeaveService();
        foreach (['reviewer', 'director', 'deputy', 'other'] as $who) {
            $this->assertRefused($s->decide($id, 'approve', $this->u[$who], null), 'ผู้ที่มีสิทธิ์');
        }
        $this->assertRefused($s->decide($id, 'approve', $this->u['requester'], null), 'ของตนเอง');
        $s->decide($id, 'approve', $this->u['officer'], null);
        $this->assertRefused($s->decide($id, 'approve', $this->u['officer'], null), 'ผู้ที่มีสิทธิ์');
        $s->decide($id, 'approve', $this->u['reviewer'], null);
        $this->assertRefused($s->decide($id, 'approve', $this->u['deputy'], null), 'ผู้ที่มีสิทธิ์');
        $this->assertOk($s->decide($id, 'approve', $this->u['director'], null));
        $this->assertRefused($s->decide($id, 'approve', $this->u['director'], null), 'เสร็จสิ้น');
    }

    public function testClerkCannotCheckOwnRequest(): void
    {
        LeaveAdmin::saveAssignments([$this->u['officer']->id => ['reviewer' => $this->u['reviewer']->id, 'approver' => $this->u['director']->id]]);
        $id = $this->file([], 'officer')['id'];
        $this->assertRefused((new LeaveService())->decide($id, 'approve', $this->u['officer'], null), 'ของตนเอง');
    }

    public function testRejectionNeedsReason(): void
    {
        $id = $this->file()['id'];
        $s = new LeaveService();
        $this->assertRefused($s->decide($id, 'reject', $this->u['officer'], null), 'เหตุผล');
        $this->assertOk($s->decide($id, 'reject', $this->u['officer'], 'เอกสารไม่ครบ'));
        $this->assertSame('rejected', $this->statusOf($id));
        $this->assertOk($this->file()); // the dates are free again
    }

    public function testSkipReviewerAndDelegate(): void
    {
        $this->assertRefused($this->file(['approver_override' => $this->u['other']->id]), 'ผู้ปฏิบัติราชการแทน');
        $id = $this->file(['skip_reviewer' => true, 'approver_override' => $this->u['deputy']->id])['id'];
        $s = new LeaveService();
        $s->decide($id, 'approve', $this->u['officer'], null);
        $this->assertSame('reviewed', $this->statusOf($id));
        $this->assertRefused($s->decide($id, 'approve', $this->u['director'], null), 'ผู้ที่มีสิทธิ์');
        $this->assertOk($s->decide($id, 'approve', $this->u['deputy'], null));
    }

    public function testMissingAssignmentAndSelfApproval(): void
    {
        $this->assertRefused($this->file([], 'other'), 'ยังไม่ได้กำหนด');
        LeaveAdmin::saveAssignments([$this->u['deputy']->id => ['reviewer' => null, 'approver' => $this->u['director']->id]]);
        $this->assertRefused($this->file(['skip_reviewer' => true, 'approver_override' => $this->u['deputy']->id], 'deputy'), 'ตนเอง');
    }

    public function testSchoolDirectorUsesOwnApproverAndSkipsReviewer(): void
    {
        $this->assertRefused($this->file(['approver_override' => $this->u['deputy']->id], 'school'), 'ผอ.โรงเรียน');
        $r = $this->file([], 'school');
        $this->assertOk($r);
        $req = LeaveRequest::find($r['id']);
        $this->assertSame([1, null, $this->u['director']->id], [(int) $req['skip_reviewer'], $req['reviewer_id'], (int) $req['approver_id']]);
        (new LeaveService())->decide($r['id'], 'approve', $this->u['officer'], null);
        $this->assertSame('reviewed', $this->statusOf($r['id']));
    }

    public function testDayRules(): void
    {
        Holiday::import(['2027-02-03' => 'วันหยุดทดสอบ']);
        $this->assertSame(4, LeaveService::countDays('2027-02-01', '2027-02-07'));
        $this->assertRefused($this->file(['start_date' => '2027-02-06', 'end_date' => '2027-02-07']), 'ไม่มีวันทำการ');
        $this->assertRefused($this->file(['start_date' => '2027-02-03', 'end_date' => '2027-02-03']), 'ไม่มีวันทำการ');
        $this->assertRefused($this->file(['start_date' => '2027-02-05', 'end_date' => '2027-02-01']), 'ก่อนวันที่เริ่มต้น');
        $this->assertRefused($this->file(['start_date' => '2027-02-01', 'end_date' => '2027-05-07']), '60 วันทำการ');
        $this->assertRefused($this->file(['start_date' => '2027-02-01', 'end_date' => '2027-06-30']), '120 วันปฏิทิน');
    }

    public function testOverlapIsPerPersonAndIncludesPending(): void
    {
        $this->assertOk($this->file());
        $this->assertRefused($this->file(['start_date' => '2027-02-05', 'end_date' => '2027-02-08']), 'ทับซ้อน');
        $this->assertRefused($this->file(['start_date' => '2027-01-25', 'end_date' => '2027-02-26']), 'ทับซ้อน');
        $this->assertOk($this->file(['start_date' => '2027-02-08', 'end_date' => '2027-02-08']));
        $this->assertOk($this->file([], 'school'));
    }

    public function testVacationBalance(): void
    {
        $id = $this->u['requester']->id;
        LeaveAdmin::saveBalances(2570, [$id => ['carried' => 2.0, 'annual' => 4.0]]);
        $this->assertSame(6.0, LeaveService::vacationBalance($id, '2027-02-01')['remaining']);
        $this->assertSame(20.0, LeaveService::vacationBalance($id, '2027-10-01')['remaining']); // next budget year, defaults
        $this->assertOk($this->file(['leave_type' => 'vacation'])); // 5 days, still pending
        $this->assertSame(1.0, LeaveService::vacationBalance($id, '2027-02-01')['remaining']);
        $this->assertRefused($this->file(['leave_type' => 'vacation', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02']), 'ไม่พอ');
        $this->assertOk($this->file(['leave_type' => 'vacation', 'start_date' => '2027-03-01', 'end_date' => '2027-03-01']));
        $this->assertOk($this->file(['leave_type' => 'sick', 'start_date' => '2027-03-02', 'end_date' => '2027-03-05'])); // not counted
        $this->assertRefused($this->file(['leave_type' => 'vacation', 'start_date' => '2027-09-30', 'end_date' => '2027-10-01']), 'ข้ามปีงบประมาณ');
        $row = array_column(LeaveAdmin::balances(2570), null, 'id')[$id];
        $this->assertSame([6.0, 6.0, 0.0], [$row['total'], $row['used'], $row['remaining']]);
    }

    public function testPartialCancellationReturnsDays(): void
    {
        $id = $this->u['requester']->id;
        $leave = $this->approved(['leave_type' => 'vacation']);
        $this->assertSame(15.0, LeaveService::vacationBalance($id, '2027-02-01')['remaining']);

        $this->assertRefused($this->cancel($leave, '2027-01-29', '2027-02-02'), 'ภายในช่วงวันลาเดิม');
        $this->assertRefused($this->cancel($leave, '2027-02-04', '2027-02-05', 'other'), 'ไม่พบ');
        $c = $this->cancel($leave, '2027-02-04', '2027-02-05');
        $this->assertOk($c);
        $this->assertRefused($this->cancel($leave, '2027-02-05', '2027-02-05'), 'อยู่แล้ว');
        $this->assertSame(15.0, LeaveService::vacationBalance($id, '2027-02-01')['remaining'], 'pending cancellation gives nothing back');
        $this->assertRefused($this->file(['start_date' => '2027-02-04', 'end_date' => '2027-02-04']), 'ทับซ้อน');

        $this->approve($c['id']);
        $this->assertSame(17.0, LeaveService::vacationBalance($id, '2027-02-01')['remaining']);
        $this->assertSame(1, LeaveRequest::countOnDate('2027-02-03'));
        $this->assertSame(0, LeaveRequest::countOnDate('2027-02-04'));
        $this->assertCount(0, LeaveRequest::onDate('2027-02-04'));
        $this->assertOk($this->file(['start_date' => '2027-02-04', 'end_date' => '2027-02-04']));
        $this->assertRefused($this->file(['start_date' => '2027-02-03', 'end_date' => '2027-02-04']), 'ทับซ้อน');
        $this->assertOk($this->cancel($leave, '2027-02-01', '2027-02-03'));
        $this->assertRefused($this->cancel($leave, '2027-02-01', '2027-02-05'), 'อยู่แล้ว');
        $this->assertRefused($this->cancel($c['id'], '2027-02-04', '2027-02-04'), 'ไม่พบ');
    }

    /** A holiday removed later makes the range longer than the leave: total must still not exceed it. */
    public function testCancellationCannotExceedOriginalDays(): void
    {
        Holiday::import(['2027-02-03' => 'วันหยุดทดสอบ']);
        $leave = $this->approved();
        Holiday::delete('2027-02-03');
        $this->assertRefused($this->cancel($leave, '2027-02-01', '2027-02-05'), 'เกินวันลาเดิม');
    }

    public function testOnlyApprovedLeaveCanBeCancelled(): void
    {
        $this->assertRefused($this->cancel($this->file()['id'], '2027-02-01', '2027-02-01'), 'อนุมัติแล้ว');
    }

    public function testHandoverMustBeConfirmedBeforeForwarding(): void
    {
        $this->assertRefused($this->file(['handover_id' => $this->u['requester']->id]), 'ผู้รับมอบงาน');
        $s = new LeaveService();
        $id = $this->file(['handover_id' => $this->u['other']->id])['id'];
        $this->assertRefused($s->decide($id, 'approve', $this->u['officer'], null), 'ยังไม่ยืนยัน');
        $this->assertRefused($s->confirmHandover($id, $this->u['reviewer']), 'ไม่พบ');
        $this->assertOk($s->confirmHandover($id, $this->u['other']));
        $this->assertOk($s->decide($id, 'approve', $this->u['officer'], null));

        $id = $this->file(['handover_id' => $this->u['other']->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-01'])['id'];
        $this->assertOk($s->decide($id, 'approve', $this->u['officer'], null, handoverSeen: true));
        $this->assertSame(1, (int) LeaveRequest::find($id)['handover_confirmed']);
    }

    public function testEditAndWithdrawOnlyBeforeChecking(): void
    {
        $s = new LeaveService();
        $id = $this->file()['id'];
        $this->assertOk($s->edit($id, $this->input(['end_date' => '2027-02-02']), $this->u['requester']));
        $this->assertSame('2.0', (string) LeaveRequest::find($id)['days']);
        $this->assertRefused($s->edit($id, $this->input(), $this->u['other']), 'ไม่พบ');
        $s->decide($id, 'approve', $this->u['officer'], null);
        $this->assertRefused($s->edit($id, $this->input(), $this->u['requester']), 'ตรวจสอบ');
        $this->assertRefused($s->withdraw($id, $this->u['requester']), 'ตรวจสอบ');
        $id = $this->file(['start_date' => '2027-03-01', 'end_date' => '2027-03-01'])['id'];
        $this->assertRefused($s->withdraw($id, $this->u['other']), 'ไม่พบ');
        $this->assertOk($s->withdraw($id, $this->u['requester']));
        $this->assertOk($this->file(['start_date' => '2027-03-01', 'end_date' => '2027-03-01']));
    }

    public function testBulkStageGuard(): void
    {
        $id = $this->file()['id'];
        $this->assertRefused((new LeaveService())->decide($id, 'approve', $this->u['officer'], null, expected: 'reviewed'), 'ขั้นตอนนี้');
        $this->assertSame('submitted', $this->statusOf($id));
    }

    public function testWhoCanView(): void
    {
        $req = LeaveRequest::find($this->file(['handover_id' => $this->u['other']->id])['id']);
        foreach (['requester' => true, 'reviewer' => true, 'director' => true, 'officer' => true, 'other' => false, 'deputy' => false, 'school' => false] as $who => $expected) {
            $this->assertSame($expected, LeaveService::canView($req, $this->u[$who]), $who);
        }
    }

    public function testStatsRegisterAndDashboardAgree(): void
    {
        $id = $this->u['requester']->id;
        $leave = $this->approved(['leave_type' => 'vacation']);
        $this->approve($this->cancel($leave, '2027-02-05', '2027-02-05')['id']);
        $this->approved(['start_date' => '2027-03-01', 'end_date' => '2027-03-02']);
        $this->file(['start_date' => '2027-04-01', 'end_date' => '2027-04-01']); // pending: not in statistics
        $year = BudgetYear::get(2570);
        $stats = array_column(LeaveRequest::stats($year['start'], $year['end']), null, 'id')[$id];
        $this->assertSame([4.0, 1, 2.0, 1, 0.0], [(float) $stats['vacation_days'], (int) $stats['vacation_times'], (float) $stats['sick_days'], (int) $stats['sick_times'], (float) $stats['personal_days']]);
        $this->assertCount(1, LeaveRequest::stats($year['start'], $year['end'], true));
        $taken = LeaveRequest::takenByType($id, $year['start'], $year['end']);
        $this->assertSame([4.0, 2.0], [$taken['vacation'], $taken['sick']]);

        $this->assertSame(4, LeaveRequest::register([], 1)['total']);
        $this->assertSame(1, LeaveRequest::register(['kind' => 'cancel'], 1)['total']);
        $this->assertSame(1, LeaveRequest::register(['q' => leave_no($leave)], 1)['total']);
        $this->assertSame(4, LeaveRequest::register(['q' => 'ทดสอบ requester'], null)['total']);
        $this->assertSame(0, LeaveRequest::register(['q' => '%'], 1)['total'], 'wildcards are literal');
        $this->assertSame(1, LeaveRequest::register(['from' => '2027-03-01', 'to' => '2027-03-31'], 1)['total']);

        $todo = array_column(PendingWork::forUser($this->u['officer'])['todo'], 'count', 'label');
        $this->assertSame(count(LeaveRequest::queue('submitted', $this->u['officer']->id)), $todo['ตรวจสอบใบลา']);
        $this->assertSame([['label' => 'การลา', 'count' => 1, 'url' => '/leave/requests']], PendingWork::forUser($this->u['requester'])['mine']);
    }

    public function testBudgetYears(): void
    {
        $this->assertSame([2570, '2026-10-01', '2027-09-30'], array_slice(array_values(BudgetYear::forDate('2026-12-29')), 0, 3));
        $this->assertSame(2569, BudgetYear::forDate('2026-09-30')['year']);
        BudgetYear::save(2569, '2026-01-01', '2026-12-31', true);
        $this->assertSame(2569, BudgetYear::forDate('2026-12-29')['year']);
        $this->assertSame(2569, BudgetYear::current()['year']);
        $this->assertSame(2569, BudgetYear::overlapping(2570, '2026-10-01', '2027-09-30'));
        BudgetYear::save(2570, '2027-01-01', '2027-12-31', true);
        $this->assertSame(1, (int) $this->value('SELECT SUM(is_current) FROM budget_years'));
    }
}
