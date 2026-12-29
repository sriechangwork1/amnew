<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\TravelAdmin;
use App\Models\TravelRequest;
use App\Models\User;
use Throwable;

/**
 * Business rules for travel permissions. Each approval step is checked against the
 * user recorded on the request (or the clerk list), never against client input.
 */
final class TravelService
{
    /** Approval chain: current status => who acts and the status after the step. */
    public const STAGES = [
        'submitted'     => ['actor' => 'clerk',    'next' => 'clerk_checked'],
        'clerk_checked' => ['actor' => 'reviewer', 'next' => 'reviewed'],
        'reviewed'      => ['actor' => 'approver', 'next' => 'approved'],
    ];

    /** Requester, anyone named on this request, or staff. */
    public static function canView(array $req, User $user): bool
    {
        $named = [(int) $req['user_id'], (int) ($req['reviewer_id'] ?? 0), (int) ($req['approver_id'] ?? 0), (int) ($req['clerk_id'] ?? 0)];
        return in_array($user->id, $named, true) || TravelAdmin::isStaff($user);
    }

    /**
     * @param array{subject: string, destination: string, vehicle: ?string, skip_reviewer: bool,
     *              approver_override: ?int, dates: string[], attachment: ?array} $input
     * @return array{ok: bool, id?: int, error?: string}
     */
    public function create(array $input, User $user): array
    {
        $assign = TravelAdmin::assignmentFor($user->id);
        $skip = $input['skip_reviewer'];
        $reviewerId = $skip ? null : self::toInt($assign['reviewer_id'] ?? null);
        if (!$skip && $reviewerId === null) {
            return $this->fail('ยังไม่ได้กำหนดผู้บังคับบัญชาขั้นต้นของคุณ กรุณาติดต่อเจ้าหน้าที่');
        }

        $override = $input['approver_override'];
        if ($override !== null && !TravelAdmin::isDelegate($override)) {
            return $this->fail('ผู้อนุมัติที่เลือกไม่อยู่ในรายชื่อผู้ปฏิบัติราชการแทน');
        }
        $approverId = $override ?? self::toInt($assign['approver_id'] ?? null);
        if ($approverId === null) {
            return $this->fail('ยังไม่ได้กำหนดผู้อนุมัติของคุณ กรุณาติดต่อเจ้าหน้าที่');
        }
        if ($approverId === $user->id || $reviewerId === $user->id) {
            return $this->fail('ไม่สามารถกำหนดตนเองเป็นผู้พิจารณาได้');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $id = TravelRequest::insert([
                'user_id'         => $user->id,
                'subject'         => $input['subject'],
                'destination'     => $input['destination'],
                'vehicle'         => $input['vehicle'],
                'skip_reviewer'   => $skip ? 1 : 0,
                'reviewer_id'     => $reviewerId,
                'approver_id'     => $approverId,
            ]);
            foreach ($input['dates'] as $date) {
                TravelRequest::addDate($id, $date);
            }
            TravelRequest::log($id, $user->id, 'created');
            if ($input['attachment'] !== null) {
                (new DocumentService())->attach($input['attachment'], 'travel', $id, 'attachment', $user->id);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $this->finishStep($id, $user, final: false, newRequest: true);
        return ['ok' => true, 'id' => $id];
    }

    /** One approval step. For rejection, $comment is the required reason. @return array{ok: bool, error?: string} */
    public function decide(int $id, string $decision, User $user, ?string $comment): array
    {
        $req = TravelRequest::find($id);
        if ($req === null) {
            return $this->fail('ไม่พบคำขอขออนุญาตไปราชการ');
        }
        $stage = self::STAGES[$req['status']] ?? null;
        if ($stage === null) {
            return $this->fail('คำขอนี้ดำเนินการเสร็จสิ้นแล้ว');
        }
        if ((int) $req['user_id'] === $user->id) {
            return $this->fail('ไม่สามารถพิจารณาคำขอของตนเองได้');
        }

        $allowed = match ($stage['actor']) {
            'clerk'    => TravelAdmin::isClerk($user->id),
            'reviewer' => self::toInt($req['reviewer_id']) === $user->id,
            'approver' => self::toInt($req['approver_id']) === $user->id,
        };
        if (!$allowed) {
            return $this->fail('คำขอนี้อยู่ในขั้นตอนของผู้ที่มีสิทธิ์เท่านั้น');
        }

        if ($decision === 'reject') {
            if ($comment === null) {
                return $this->fail('กรุณาระบุเหตุผลในการไม่อนุมัติ');
            }
            if (mb_strlen($comment) > 500) {
                return $this->fail('เหตุผลยาวเกิน 500 ตัวอักษร');
            }
            $fields = ['remark' => $comment] + ($stage['actor'] === 'clerk' ? ['clerk_id' => $user->id] : []);
            if (!TravelRequest::update($id, $req['status'], 'rejected', $fields, true)) {
                return $this->fail('คำขอนี้ได้รับการพิจารณาไปแล้ว');
            }
            TravelRequest::log($id, $user->id, 'rejected', $comment);
            $this->finishStep($id, $user, final: true);
            return ['ok' => true];
        }

        $fields = match ($stage['actor']) {
            'clerk'    => ['clerk_id' => $user->id, 'clerk_comment' => $comment],
            'reviewer' => ['reviewer_comment' => $comment],
            'approver' => ['order_text' => $comment],
        };
        // Requests that skip the reviewer go straight from the clerk to the approver.
        $next = ($stage['actor'] === 'clerk' && (bool) $req['skip_reviewer']) ? 'reviewed' : $stage['next'];
        $final = $next === 'approved';

        if (!TravelRequest::update($id, $req['status'], $next, $fields, $final)) {
            return $this->fail('คำขอนี้ได้รับการพิจารณาไปแล้ว');
        }
        TravelRequest::log($id, $user->id, $final ? 'approved' : 'forwarded', $comment);
        $this->finishStep($id, $user, $final);
        return ['ok' => true];
    }

    /** @return array{ok: bool, error?: string} */
    public function cancel(int $id, User $user): array
    {
        $req = TravelRequest::find($id);
        if ($req === null || (int) $req['user_id'] !== $user->id) {
            return $this->fail('ไม่พบคำขอขออนุญาตไปราชการ');
        }
        if ($req['status'] !== 'submitted') {
            return $this->fail('ยกเลิกได้เฉพาะคำขอที่ยังไม่ได้รับการตรวจสอบ');
        }
        if (!TravelRequest::update($id, 'submitted', 'cancelled', [], false)) {
            return $this->fail('ยกเลิกได้เฉพาะคำขอที่ยังไม่ได้รับการตรวจสอบ');
        }
        TravelRequest::log($id, $user->id, 'cancelled');
        return ['ok' => true];
    }

    /** @return array{ok: bool, error?: string} */
    public function report(int $id, string $text, User $user): array
    {
        $req = TravelRequest::find($id);
        if ($req === null || (int) $req['user_id'] !== $user->id) {
            return $this->fail('ไม่พบคำขอขออนุญาตไปราชการ');
        }
        if ($req['status'] !== 'approved') {
            return $this->fail('บันทึกรายงานได้เมื่อคำขอได้รับอนุมัติแล้วเท่านั้น');
        }
        TravelRequest::setReport($id, $text);
        TravelRequest::log($id, $user->id, 'reported');
        return ['ok' => true];
    }

    /** PDF, Drive and email after a step has been committed. */
    private function finishStep(int $id, User $user, bool $final, bool $newRequest = false): void
    {
        $req = TravelRequest::find($id);
        if ($final || $newRequest) {
            (new FormService())->travel($req, $user->id);
            (new DocumentService())->syncRequest('travel', $id);
        }
        if ($final) {
            (new MailService())->travelDecided($req);
            return;
        }
        $ids = match ($req['status']) {
            'submitted'     => TravelAdmin::clerkIds(),
            'clerk_checked' => [(int) $req['reviewer_id']],
            'reviewed'      => [(int) $req['approver_id']],
            default         => [],
        };
        (new MailService())->stageWaiting(travel_no($id), 'ขออนุญาตไปราชการ', '/travel/requests/' . $id, array_diff($ids, [(int) $req['user_id']]));
    }

    private static function toInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /** @return array{ok: bool, error: string} */
    private function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message];
    }
}
