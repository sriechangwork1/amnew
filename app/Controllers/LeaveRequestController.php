<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\BudgetYear;
use App\Models\Document;
use App\Models\LeaveAdmin;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\LeaveService;

final class LeaveRequestController extends Controller
{
    public function index(): void
    {
        $status = (string) ($_GET['status'] ?? '');
        $status = in_array($status, LeaveRequest::STATUSES, true) ? $status : '';
        $this->view('leave/index', [
            'pageTitle' => 'ทะเบียนการลาของฉัน',
            'requests'  => LeaveRequest::ownedBy(Auth::user()->id, $status),
            'filter'    => $status,
            'balance'   => LeaveService::vacationBalance(Auth::user()->id, date('Y-m-d')),
        ]);
    }

    public function create(): void
    {
        $this->form(null, ['leave_type' => ($_GET['type'] ?? '') === 'vacation' ? 'vacation' : 'sick']);
    }

    public function edit(string $id): void
    {
        $req = LeaveRequest::find((int) $id);
        if ($req === null || (int) $req['user_id'] !== Auth::user()->id || $req['kind'] !== 'leave') {
            abort(404);
        }
        if ($req['status'] !== 'submitted') {
            Session::flash('error', 'แก้ไขได้เฉพาะคำขอที่ยังไม่ได้รับการตรวจสอบ');
            redirect('/leave/requests/' . (int) $id);
        }
        $assign = LeaveAdmin::assignmentFor(Auth::user()->id);
        $values = $req;
        if (!$req['skip_reviewer']) {
            unset($values['skip_reviewer']);
        }
        if ((int) $req['approver_id'] === (int) ($assign['approver_id'] ?? 0)) {
            unset($values['approver_id']); // the normal approver, not an override
        }
        $this->form((int) $id, $values);
    }

    public function store(): void
    {
        $this->save(null, '/leave/requests/create' . (($_POST['leave_type'] ?? '') === 'vacation' ? '?type=vacation' : ''));
    }

    public function update(string $id): void
    {
        $this->save((int) $id, '/leave/requests/' . (int) $id . '/edit');
    }

    /** Working days in a range, for the live hint on the form. The server counts again on submit. */
    public function days(): void
    {
        $start = $this->dateOrNull($_GET['start'] ?? null);
        $end = $this->dateOrNull($_GET['end'] ?? null);
        if ($start === null || $end === null || $start > $end || LeaveRequest::calendarDays($start, $end) > 400) {
            $this->json(['days' => null]);
        }
        $this->json(['days' => LeaveService::countDays($start, $end)]);
    }

    public function show(string $id): void
    {
        $user = Auth::user();
        $req = LeaveRequest::find((int) $id);
        if ($req === null || !LeaveService::canView($req, $user)) {
            abort(404);
        }
        $year = BudgetYear::forDate($req['start_date']);
        $this->view('leave/show', [
            'pageTitle'     => 'รายละเอียดคำขอลา',
            'req'           => $req,
            'refLeave'      => $req['ref_leave_id'] !== null ? LeaveRequest::find((int) $req['ref_leave_id']) : null,
            'cancellations' => $req['kind'] === 'leave' ? LeaveRequest::activeCancellations((int) $id) : [],
            'taken'         => LeaveRequest::takenByType((int) $req['user_id'], $year['start'], $year['end'], (int) $id),
            'year'          => $year['year'],
            'logs'          => LeaveRequest::logs((int) $id),
            'documents'     => Document::forRequest('leave', (int) $id),
            'actor'         => LeaveService::STAGES[$req['status']]['actor'] ?? null,
            'canAct'        => LeaveService::canAct($req, $user),
            'isOwner'       => (int) $req['user_id'] === $user->id,
        ]);
    }

    public function withdraw(string $id): void
    {
        $result = (new LeaveService())->withdraw((int) $id, Auth::user());
        $this->done($result, 'ยกเลิกคำขอแล้ว', $result['ok'] ? '/leave/requests' : '/leave/requests/' . (int) $id);
    }

    public function decide(string $id): void
    {
        [$decision, $comment] = $this->decision('/leave/requests/' . (int) $id);
        $result = (new LeaveService())->decide((int) $id, $decision, Auth::user(), $comment, isset($_POST['handover_seen']));
        $this->done($result, $decision === 'approve' ? 'บันทึกความเห็นแล้ว' : 'บันทึกการไม่อนุมัติแล้ว', '/leave/requests/' . (int) $id);
    }

    // ----- queues for each approval stage -----

    public function checker(): void
    {
        if (!LeaveAdmin::isChecker(Auth::user()->id)) {
            abort(403, 'เฉพาะเจ้าหน้าที่การลา');
        }
        $this->queue('submitted', 'ตรวจสอบคำขอลา (เจ้าหน้าที่การลา)');
    }

    public function reviewer(): void
    {
        $this->queue('checked', 'ให้ความเห็นชอบ (ผู้บังคับบัญชาขั้นต้น)');
    }

    public function grant(): void
    {
        $this->queue('reviewed', 'อนุมัติ / คำสั่ง');
    }

    /** Decide several requests at once. Each one passes the same permission checks on its own. */
    public function grantSelected(): void
    {
        [$decision, $comment] = $this->decision('/leave/grant');
        $ids = array_unique(array_filter(array_map(
            static fn (mixed $v): int => is_string($v) && ctype_digit($v) ? (int) $v : 0,
            is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [],
        )));
        if ($ids === [] || count($ids) > 100) {
            Session::flash('error', $ids === [] ? 'กรุณาเลือกอย่างน้อย 1 รายการ' : 'เลือกได้ไม่เกิน 100 รายการต่อครั้ง');
            redirect('/leave/grant');
        }
        $service = new LeaveService();
        $done = 0;
        $errors = [];
        foreach ($ids as $id) {
            $result = $service->decide($id, $decision, Auth::user(), $comment, expected: 'reviewed');
            $result['ok'] ? $done++ : $errors[] = leave_no($id) . ': ' . $result['error'];
        }
        if ($done > 0) {
            Session::flash('success', ($decision === 'approve' ? 'อนุมัติแล้ว ' : 'บันทึกไม่อนุมัติแล้ว ') . $done . ' รายการ');
        }
        if ($errors !== []) {
            Session::flash('error', 'ไม่สำเร็จ ' . count($errors) . ' รายการ · ' . implode(' · ', array_slice($errors, 0, 5)));
        }
        redirect('/leave/grant');
    }

    // ----- handover -----

    public function handover(): void
    {
        $this->view('leave/handover', ['pageTitle' => 'รับมอบงาน', 'requests' => LeaveRequest::handoversTo(Auth::user()->id)]);
    }

    public function confirmHandover(string $id): void
    {
        $this->done((new LeaveService())->confirmHandover((int) $id, Auth::user()), 'ยืนยันรับมอบงานแล้ว', '/leave/handover');
    }

    // ----- cancelling approved leave -----

    public function cancelIndex(): void
    {
        $this->view('leave/cancel_index', ['pageTitle' => 'ขอยกเลิกวันลา', 'leaves' => LeaveRequest::approvedLeaves(Auth::user()->id)]);
    }

    public function cancelCreate(): void
    {
        $leave = LeaveRequest::find((int) ($_GET['ref'] ?? 0));
        if ($leave === null || (int) $leave['user_id'] !== Auth::user()->id || $leave['kind'] !== 'leave' || $leave['status'] !== 'approved') {
            Session::flash('error', 'กรุณาเลือกการลาที่ได้รับอนุมัติแล้ว');
            redirect('/leave/cancel');
        }
        $this->view('leave/cancel_create', $this->approverOptions() + [
            'pageTitle'     => 'ขอยกเลิกวันลา',
            'leave'         => $leave,
            'cancellations' => LeaveRequest::activeCancellations((int) $leave['id']),
            'old'           => Session::pull('_old', []),
            'errors'        => Session::pull('_errors', []),
        ]);
    }

    public function cancelStore(): void
    {
        $ref = (int) ($_POST['ref_leave_id'] ?? 0);
        $back = '/leave/cancel/create?ref=' . $ref;
        $validator = Validator::make($_POST, [
            'ref_leave_id' => 'required|integer|gte:1',
            'start_date'   => 'required|date',
            'end_date'     => 'required|date',
            'reason'       => 'string|max:500',
            'written_at'   => 'string|max:150',
            'approver_id'  => 'integer|gte:1',
        ]);
        if ($validator->fails()) {
            $this->backWithErrors($back, $validator->errors());
        }
        $result = (new LeaveService())->requestCancellation([
            'ref_leave_id'      => $ref,
            'start_date'        => $this->input('start_date'),
            'end_date'          => $this->input('end_date'),
            'reason'            => $this->input('reason') ?: null,
            'written_at'        => $this->input('written_at') ?: null,
            'skip_reviewer'     => isset($_POST['skip_reviewer']),
            'approver_override' => (int) $this->input('approver_id') ?: null,
        ], Auth::user());
        if (!$result['ok']) {
            $this->backWithErrors($back, [$result['field'] => $result['error']]);
        }
        Session::flash('success', 'ส่งคำขอยกเลิกวันลาแล้ว รอเจ้าหน้าที่ตรวจสอบ');
        redirect('/leave/requests/' . $result['id']);
    }

    /** @param array<string, mixed> $values  initial field values */
    private function form(?int $id, array $values): void
    {
        $user = Auth::user();
        $old = Session::pull('_old', []);
        $values = $old !== [] ? $old : $values;
        $date = $this->dateOrNull($values['start_date'] ?? null) ?? date('Y-m-d');
        $year = BudgetYear::forDate($date);
        $this->view('leave/create', $this->approverOptions() + [
            'pageTitle' => $id === null ? 'เขียนใบลา' : 'แก้ไขใบลา ' . leave_no($id),
            'id'        => $id,
            'values'    => $values,
            'errors'    => Session::pull('_errors', []),
            'user'      => $user,
            'people'    => array_values(array_filter(User::active(), static fn (array $u): bool => $u['id'] !== $user->id)),
            'year'      => $year['year'],
            'taken'     => LeaveRequest::takenByType($user->id, $year['start'], $year['end'], $id),
            'balance'   => LeaveService::vacationBalance($user->id, $date, $id),
            'lastSick'  => LeaveRequest::lastSick($user->id),
        ]);
    }

    /** @return array{assignment: ?array, school: ?array, delegates: array} */
    private function approverOptions(): array
    {
        $id = Auth::user()->id;
        return [
            'assignment' => LeaveAdmin::assignmentFor($id),
            'school'     => LeaveAdmin::schoolApproverFor($id),
            'delegates'  => array_values(array_filter(LeaveAdmin::delegates(), static fn (array $d): bool => $d['id'] !== $id)),
        ];
    }

    private function save(?int $id, string $back): never
    {
        $type = $this->input('leave_type');
        $validator = Validator::make($_POST, [
            'leave_type'       => 'required|in:' . implode(',', array_keys(LeaveRequest::TYPES)),
            'written_at'       => 'string|max:150',
            'reason'           => ($type === 'sick' ? '' : 'required|') . 'string|max:500',
            'start_date'       => 'required|date',
            'end_date'         => 'required|date',
            'last_leave_start' => 'date',
            'last_leave_end'   => 'date',
            'address'          => 'string|max:255',
            'phone'            => 'string|max:30|regex:/^[0-9+() ,-]+$/',
            'approver_id'      => 'integer|gte:1',
            'handover_id'      => 'integer|gte:1',
        ]);
        $errors = $validator->errors();
        if (($this->input('last_leave_start') === '') !== ($this->input('last_leave_end') === '')) {
            $errors['last_leave_end'] ??= 'กรุณากรอกวันที่ให้ครบทั้งสองช่อง';
        } elseif ($this->input('last_leave_start') > $this->input('last_leave_end')) {
            $errors['last_leave_end'] ??= 'วันที่สิ้นสุดต้องไม่ก่อนวันที่เริ่มต้น';
        }
        $upload = DocumentService::check($_FILES['attachment'] ?? []);
        if (!$upload['ok']) {
            $errors['attachment'] = (string) $upload['error'];
        }
        if ($errors !== []) {
            $this->backWithErrors($back, $errors);
        }

        $input = [
            'leave_type'        => $type,
            'written_at'        => $this->input('written_at') ?: null,
            'reason'            => $this->input('reason') ?: null,
            'start_date'        => $this->input('start_date'),
            'end_date'          => $this->input('end_date'),
            'last_leave_start'  => $this->input('last_leave_start') ?: null,
            'last_leave_end'    => $this->input('last_leave_end') ?: null,
            'address'           => $this->input('address') ?: null,
            'phone'             => $this->input('phone') ?: null,
            'skip_reviewer'     => isset($_POST['skip_reviewer']),
            'approver_override' => (int) $this->input('approver_id') ?: null,
            'handover_id'       => (int) $this->input('handover_id') ?: null,
            'attachment'        => $upload['file'],
        ];
        $service = new LeaveService();
        $result = $id === null ? $service->create($input, Auth::user()) : $service->edit($id, $input, Auth::user());
        if (!$result['ok']) {
            $this->backWithErrors($back, [$result['field'] => $result['error']]);
        }
        Session::flash('success', $id === null ? 'ส่งใบลาแล้ว รอเจ้าหน้าที่ตรวจสอบ' : 'บันทึกการแก้ไขใบลาแล้ว');
        redirect('/leave/requests/' . $result['id']);
    }

    private function queue(string $status, string $title): void
    {
        $this->view('leave/queue', [
            'pageTitle' => $title,
            'requests'  => LeaveRequest::queue($status, Auth::user()->id),
            'bulk'      => $status === 'reviewed',
        ]);
    }

    /** Read and check the decision form. @return array{0: string, 1: ?string} */
    private function decision(string $back): array
    {
        $decision = $this->input('decision');
        $comment = $this->input('remark');
        if (!in_array($decision, ['approve', 'reject'], true)) {
            Session::flash('error', 'คำสั่งไม่ถูกต้อง');
            redirect($back);
        }
        if (mb_strlen($comment) > 1000) {
            Session::flash('error', 'ความเห็นยาวเกิน 1,000 ตัวอักษร');
            redirect($back);
        }
        return [$decision, $comment !== '' ? $comment : null];
    }

    /** @param array{ok: bool, error?: string} $result */
    private function done(array $result, string $message, string $path): never
    {
        Session::flash($result['ok'] ? 'success' : 'error', $result['ok'] ? $message : (string) $result['error']);
        redirect($path);
    }
}
