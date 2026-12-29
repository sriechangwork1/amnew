<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\BudgetYear;
use App\Models\Holiday;
use App\Models\LeaveAdmin;
use App\Models\LeaveRequest;
use App\Models\User;
use Throwable;

/**
 * Business rules for leave requests and leave cancellations. Approvers come from the
 * database when the request is filed; every decision re-checks them server side.
 */
final class LeaveService
{
    /** Approval chain: current status => who acts and the status after the step. */
    public const STAGES = [
        'submitted' => ['actor' => 'checker',  'next' => 'checked'],
        'checked'   => ['actor' => 'reviewer', 'next' => 'reviewed'],
        'reviewed'  => ['actor' => 'approver', 'next' => 'approved'],
    ];

    /** Requester, the people deciding this request, leave clerks and system officers. */
    public static function canView(array $req, User $user): bool
    {
        $named = [(int) $req['user_id'], (int) ($req['reviewer_id'] ?? 0), (int) $req['approver_id']];
        return in_array($user->id, $named, true) || LeaveAdmin::isManager($user);
    }

    /** May this user decide the request at its current stage? */
    public static function canAct(array $req, User $user): bool
    {
        if ((int) $req['user_id'] === $user->id) {
            return false;
        }
        return match (self::STAGES[$req['status']]['actor'] ?? null) {
            'checker'  => LeaveAdmin::isChecker($user->id),
            'reviewer' => (int) ($req['reviewer_id'] ?? 0) === $user->id,
            'approver' => (int) $req['approver_id'] === $user->id,
            default    => false,
        };
    }

    /** @return array{year: int, carried: float, annual: float, total: float, used: float, remaining: float} */
    public static function vacationBalance(int $userId, string $date, ?int $ignoreId = null): array
    {
        $year = BudgetYear::forDate($date);
        $right = LeaveAdmin::entitlement($userId, $year['year']);
        $used = LeaveRequest::vacationUsed($userId, $year['start'], $year['end'], $ignoreId);
        $total = $right['carried'] + $right['annual'];
        return ['year' => $year['year'], ...$right, 'total' => $total, 'used' => $used, 'remaining' => $total - $used];
    }

    public static function countDays(string $start, string $end): int
    {
        return LeaveRequest::weekdays($start, $end, Holiday::between($start, $end));
    }

    /**
     * File a leave request.
     * @param array<string, mixed> $input  see fields()
     * @return array{ok: bool, id?: int, error?: string, field?: string}
     */
    public function create(array $input, User $user): array
    {
        return $this->save($input, $user, null);
    }

    /** Change a request nobody has checked yet. @param array<string, mixed> $input @return array{ok: bool, id?: int, error?: string, field?: string} */
    public function edit(int $id, array $input, User $user): array
    {
        return $this->save($input, $user, $id);
    }

    /** @param array<string, mixed> $input @return array{ok: bool, id?: int, error?: string, field?: string} */
    private function save(array $input, User $user, ?int $id): array
    {
        $result = $this->locked($user, function () use ($input, $user, $id): array {
            if ($id !== null) {
                $old = LeaveRequest::find($id, true);
                if ($old === null || (int) $old['user_id'] !== $user->id || $old['kind'] !== 'leave') {
                    return $this->fail('ไม่พบคำขอลา');
                }
                if ($old['status'] !== 'submitted') {
                    return $this->fail('แก้ไขได้เฉพาะคำขอที่ยังไม่ได้รับการตรวจสอบ');
                }
            }
            $days = $this->checkRange($input['leave_type'], $input['start_date'], $input['end_date']);
            if (!$days['ok']) {
                return $days;
            }
            if (LeaveRequest::hasOverlap($user->id, $input['start_date'], $input['end_date'], $id)) {
                return $this->fail('ช่วงวันที่ลาทับซ้อนกับคำขอลาอื่นของคุณ', 'start_date');
            }
            if ($input['leave_type'] === 'vacation') {
                if (BudgetYear::forDate($input['start_date'])['year'] !== BudgetYear::forDate($input['end_date'])['year']) {
                    return $this->fail('ลาพักผ่อนข้ามปีงบประมาณ กรุณาแยกเป็นคนละคำขอ', 'end_date');
                }
                $balance = self::vacationBalance($user->id, $input['start_date'], $id);
                if ($days['days'] > $balance['remaining']) {
                    return $this->fail(sprintf(
                        'วันลาพักผ่อนไม่พอ ขอลา %d วันทำการ คงเหลือ %s วันทำการ (ปีงบประมาณ %d)',
                        $days['days'], fmt_days($balance['remaining']), $balance['year'],
                    ), 'end_date');
                }
            }
            $handover = $input['handover_id'];
            if ($handover !== null && ($handover === $user->id || !(User::find($handover)?->active ?? false))) {
                return $this->fail('ผู้รับมอบงานที่เลือกไม่ถูกต้อง', 'handover_id');
            }
            $chain = $this->chain($user, $input['skip_reviewer'], $input['approver_override']);
            if (!$chain['ok']) {
                return $chain;
            }

            $sick = $input['leave_type'] === 'sick';
            $data = [
                'leave_type' => $input['leave_type'], 'start_date' => $input['start_date'], 'end_date' => $input['end_date'],
                'days' => $days['days'], 'written_at' => $input['written_at'],
                'last_leave_start' => $sick ? $input['last_leave_start'] : null,
                'last_leave_end' => $sick ? $input['last_leave_end'] : null,
                'address' => $input['address'], 'phone' => $input['phone'], 'reason' => $input['reason'],
                'handover_id' => $handover,
                'handover_confirmed' => (int) ($id !== null && $handover !== null && (int) $old['handover_id'] === $handover
                    && $old['start_date'] === $input['start_date'] && $old['end_date'] === $input['end_date'] && $old['handover_confirmed']),
            ] + $chain['columns'];
            if ($id === null) {
                $newId = LeaveRequest::insert($data + ['kind' => 'leave', 'user_id' => $user->id]);
            } else {
                $newId = $id;
                LeaveRequest::edit($id, $data);
            }
            LeaveRequest::log($newId, $user->id, $id === null ? 'created' : 'edited');
            if ($input['attachment'] !== null) {
                (new DocumentService())->attach($input['attachment'], 'leave', $newId, 'attachment', $user->id);
            }
            return ['ok' => true, 'id' => $newId];
        });
        if ($result['ok']) {
            $this->afterSubmit($result['id'], $user);
        }
        return $result;
    }

    /**
     * Ask to cancel part or all of an approved leave.
     * @param array{ref_leave_id: int, start_date: string, end_date: string, reason: ?string, written_at: ?string, skip_reviewer: bool, approver_override: ?int} $input
     * @return array{ok: bool, id?: int, error?: string, field?: string}
     */
    public function requestCancellation(array $input, User $user): array
    {
        $result = $this->locked($user, function () use ($input, $user): array {
            $leave = LeaveRequest::find($input['ref_leave_id'], true);
            if ($leave === null || (int) $leave['user_id'] !== $user->id || $leave['kind'] !== 'leave') {
                return $this->fail('ไม่พบคำขอลาที่อ้างอิง', 'ref_leave_id');
            }
            if ($leave['status'] !== 'approved') {
                return $this->fail('ยกเลิกวันลาได้เฉพาะการลาที่ได้รับอนุมัติแล้ว', 'ref_leave_id');
            }
            [$start, $end] = [$input['start_date'], $input['end_date']];
            if ($start > $end) {
                return $this->fail('วันที่สิ้นสุดต้องไม่ก่อนวันที่เริ่มต้น', 'end_date');
            }
            if ($start < $leave['start_date'] || $end > $leave['end_date']) {
                return $this->fail('วันที่ขอยกเลิกต้องอยู่ภายในช่วงวันลาเดิม', 'start_date');
            }
            $days = self::countDays($start, $end);
            if ($days === 0) {
                return $this->fail('ช่วงที่เลือกไม่มีวันทำการ', 'start_date');
            }
            $already = 0.0;
            foreach (LeaveRequest::activeCancellations((int) $leave['id']) as $c) {
                if ($c['start_date'] <= $end && $c['end_date'] >= $start) {
                    return $this->fail('วันที่เลือกมีคำขอยกเลิก ' . leave_no((int) $c['id']) . ' อยู่แล้ว', 'start_date');
                }
                $already += (float) $c['days'];
            }
            if ($already + $days > (float) $leave['days']) {
                return $this->fail('จำนวนวันที่ขอยกเลิกรวมกันเกินวันลาเดิม (' . fmt_days($leave['days']) . ' วัน)', 'end_date');
            }
            $chain = $this->chain($user, $input['skip_reviewer'], $input['approver_override']);
            if (!$chain['ok']) {
                return $chain;
            }
            $id = LeaveRequest::insert([
                'kind' => 'cancel', 'user_id' => $user->id, 'leave_type' => $leave['leave_type'], 'ref_leave_id' => (int) $leave['id'],
                'start_date' => $start, 'end_date' => $end, 'days' => $days, 'reason' => $input['reason'], 'written_at' => $input['written_at'],
            ] + $chain['columns']);
            LeaveRequest::log($id, $user->id, 'created');
            return ['ok' => true, 'id' => $id];
        });
        if ($result['ok']) {
            $this->afterSubmit($result['id'], $user);
        }
        return $result;
    }

    /**
     * One approval step. For rejection, $comment is the required reason.
     * @param bool $handoverSeen     the clerk ticked "รับมอบงานแล้ว"
     * @param ?string $expected      refuse unless the request is at this status (bulk approval)
     * @return array{ok: bool, error?: string}
     */
    public function decide(int $id, string $decision, User $user, ?string $comment, bool $handoverSeen = false, ?string $expected = null): array
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $result = $this->decideLocked($id, $decision, $user, $comment, $handoverSeen, $expected);
            $result['ok'] ? $pdo->commit() : $pdo->rollBack();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        if (!$result['ok']) {
            return $result;
        }

        $req = LeaveRequest::find($id);
        if (in_array($req['status'], ['approved', 'rejected'], true)) {
            (new FormService())->leave($req, $user->id);
            (new DocumentService())->syncRequest('leave', $id);
            (new MailService())->leaveDecided($req);
        } else {
            $this->notifyNext($req);
        }
        return ['ok' => true];
    }

    /** @return array{ok: bool, error?: string} */
    private function decideLocked(int $id, string $decision, User $user, ?string $comment, bool $handoverSeen, ?string $expected): array
    {
        $req = LeaveRequest::find($id, true);
        if ($req === null) {
            return $this->fail('ไม่พบคำขอลา');
        }
        $stage = self::STAGES[$req['status']] ?? null;
        if ($stage === null) {
            return $this->fail('คำขอนี้ดำเนินการเสร็จสิ้นแล้ว');
        }
        if ($expected !== null && $req['status'] !== $expected) {
            return $this->fail('คำขอนี้ไม่ได้อยู่ในขั้นตอนนี้แล้ว');
        }
        if ((int) $req['user_id'] === $user->id) {
            return $this->fail('ไม่สามารถพิจารณาคำขอของตนเองได้');
        }
        if (!self::canAct($req, $user)) {
            return $this->fail('คำขอนี้อยู่ในขั้นตอนของผู้ที่มีสิทธิ์เท่านั้น');
        }

        if ($decision === 'reject') {
            if ($comment === null) {
                return $this->fail('กรุณาระบุเหตุผลในการไม่อนุมัติ');
            }
            if (mb_strlen($comment) > 500) {
                return $this->fail('เหตุผลยาวเกิน 500 ตัวอักษร');
            }
            LeaveRequest::advance($id, $req['status'], 'rejected', ['remark' => $comment]
                + ($stage['actor'] === 'checker' ? ['checker_id' => $user->id] : []), true);
            LeaveRequest::log($id, $user->id, 'rejected', $comment);
            return ['ok' => true];
        }

        $fields = match ($stage['actor']) {
            'checker'  => ['checker_id' => $user->id, 'checker_comment' => $comment],
            'reviewer' => ['reviewer_comment' => $comment],
            'approver' => ['order_text' => $comment],
        };
        if ($stage['actor'] === 'checker' && $req['handover_id'] !== null && !$req['handover_confirmed']) {
            if (!$handoverSeen) {
                return $this->fail('ผู้รับมอบงานยังไม่ยืนยัน รอการยืนยันหรือเลือก "รับมอบงานแล้ว" ก่อนส่งต่อ');
            }
            $fields['handover_confirmed'] = 1;
        }
        // Requests that skip the reviewer go straight from the clerk to the approver.
        $next = $stage['actor'] === 'checker' && (bool) $req['skip_reviewer'] ? 'reviewed' : $stage['next'];
        $final = $next === 'approved';
        LeaveRequest::advance($id, $req['status'], $next, $fields, $final);
        LeaveRequest::log($id, $user->id, $final ? 'approved' : 'forwarded', $comment);
        return ['ok' => true];
    }

    /** The owner withdraws a request nobody has checked yet. @return array{ok: bool, error?: string} */
    public function withdraw(int $id, User $user): array
    {
        $req = LeaveRequest::find($id);
        if ($req === null || (int) $req['user_id'] !== $user->id) {
            return $this->fail('ไม่พบคำขอลา');
        }
        if (!LeaveRequest::advance($id, 'submitted', 'cancelled', [], false)) {
            return $this->fail('ยกเลิกได้เฉพาะคำขอที่ยังไม่ได้รับการตรวจสอบ');
        }
        LeaveRequest::log($id, $user->id, 'cancelled');
        return ['ok' => true];
    }

    /** @return array{ok: bool, error?: string} */
    public function confirmHandover(int $id, User $user): array
    {
        if (!LeaveRequest::confirmHandover($id, $user->id)) {
            return $this->fail('ไม่พบรายการที่รอการยืนยันรับมอบงาน');
        }
        LeaveRequest::log($id, $user->id, 'handover_confirmed');
        return ['ok' => true];
    }

    /**
     * Who reviews and approves this user's request.
     * @return array{ok: bool, columns?: array<string, mixed>, error?: string, field?: string}
     */
    private function chain(User $user, bool $skip, ?int $override): array
    {
        $school = LeaveAdmin::schoolApproverFor($user->id);
        if ($school !== null) {
            // School directors: approver from their own table, never a first-level supervisor.
            if ($override !== null) {
                return $this->fail('ผอ.โรงเรียนใช้ผู้อนุมัติตามที่เจ้าหน้าที่กำหนดเท่านั้น', 'approver_id');
            }
            [$skip, $reviewerId, $approverId] = [true, null, (int) $school['approver_id']];
        } else {
            $assign = LeaveAdmin::assignmentFor($user->id);
            $reviewerId = $skip || !isset($assign['reviewer_id']) ? null : (int) $assign['reviewer_id'];
            if (!$skip && $reviewerId === null) {
                return $this->fail('ยังไม่ได้กำหนดผู้บังคับบัญชาขั้นต้นของคุณ กรุณาติดต่อเจ้าหน้าที่', 'approver_id');
            }
            if ($override !== null && !LeaveAdmin::isDelegate($override)) {
                return $this->fail('ผู้อนุมัติที่เลือกไม่อยู่ในรายชื่อผู้ปฏิบัติราชการแทน', 'approver_id');
            }
            $approverId = $override ?? (isset($assign['approver_id']) ? (int) $assign['approver_id'] : null);
            if ($approverId === null) {
                return $this->fail('ยังไม่ได้กำหนดผู้อนุมัติของคุณ กรุณาติดต่อเจ้าหน้าที่', 'approver_id');
            }
        }
        if ($approverId === $user->id || $reviewerId === $user->id) {
            return $this->fail('ไม่สามารถกำหนดตนเองเป็นผู้พิจารณาได้', 'approver_id');
        }
        return ['ok' => true, 'columns' => ['skip_reviewer' => (int) $skip, 'reviewer_id' => $reviewerId, 'approver_id' => $approverId]];
    }

    /** @return array{ok: bool, days?: int, error?: string, field?: string} */
    private function checkRange(string $type, string $start, string $end): array
    {
        if ($start > $end) {
            return $this->fail('วันที่สิ้นสุดต้องไม่ก่อนวันที่เริ่มต้น', 'end_date');
        }
        $limit = config("leave.limits.{$type}") ?? config('leave.limits.default');
        if (LeaveRequest::calendarDays($start, $end) > $limit['calendar']) {
            return $this->fail("ลาได้ไม่เกิน {$limit['calendar']} วันปฏิทินต่อครั้ง", 'end_date');
        }
        $days = self::countDays($start, $end);
        if ($days === 0) {
            return $this->fail('ช่วงที่เลือกไม่มีวันทำการ', 'start_date');
        }
        if ($days > $limit['workdays']) {
            return $this->fail("ลาได้ไม่เกิน {$limit['workdays']} วันทำการต่อครั้ง", 'end_date');
        }
        return ['ok' => true, 'days' => $days];
    }

    /** Run $work in a transaction holding the user's row lock, so two submissions cannot both pass the checks. */
    private function locked(User $user, callable $work): array
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            User::lock($user->id);
            $result = $work();
            $result['ok'] ? $pdo->commit() : $pdo->rollBack();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private function afterSubmit(int $id, User $user): void
    {
        $req = LeaveRequest::find($id);
        (new FormService())->leave($req, $user->id);
        (new DocumentService())->syncRequest('leave', $id);
        $this->notifyNext($req);
    }

    private function notifyNext(array $req): void
    {
        $ids = match ($req['status']) {
            'submitted' => LeaveAdmin::checkerIds(),
            'checked'   => [(int) $req['reviewer_id']],
            'reviewed'  => [(int) $req['approver_id']],
            default     => [],
        };
        (new MailService())->stageWaiting(leave_no((int) $req['id']), LeaveRequest::title($req), '/leave/requests/' . $req['id'], array_diff($ids, [(int) $req['user_id']]));
    }

    /** @return array{ok: bool, error: string, field?: string} */
    private function fail(string $message, string $field = 'leave_type'): array
    {
        return ['ok' => false, 'error' => $message, 'field' => $field];
    }
}
