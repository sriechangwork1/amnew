<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Document;
use App\Models\TravelAdmin;
use App\Models\TravelRequest;
use App\Services\DocumentService;
use App\Services\TravelService;
use DateTimeImmutable;

final class TravelRequestController extends Controller
{
    private const STATUSES = ['submitted', 'clerk_checked', 'reviewed', 'approved', 'rejected', 'cancelled'];
    private const MAX_DAYS = 60;
    private const THAI_MONTHS = [
        'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
        'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม',
    ];

    public function index(): void
    {
        $user = Auth::user();
        $isStaff = TravelAdmin::isStaff($user);
        $status = (string) ($_GET['status'] ?? '');
        $status = in_array($status, self::STATUSES, true) ? $status : '';

        $this->view('travel/index', [
            'pageTitle' => 'ขออนุญาตไปราชการ',
            'requests'  => TravelRequest::list($isStaff ? null : $user?->id, $status),
            'filter'    => $status,
            'isStaff'   => $isStaff,
        ]);
    }

    public function create(): void
    {
        $user = Auth::user();
        $first = new DateTimeImmutable(date('Y-m-01'));
        $months = [];
        for ($i = 0; $i < 2; $i++) {
            $m = $first->modify("+{$i} month");
            $months[] = [
                'title' => self::THAI_MONTHS[(int) $m->format('n') - 1] . ' ' . ((int) $m->format('Y') + 543),
                'weeks' => $this->weeks((int) $m->format('Y'), (int) $m->format('n')),
            ];
        }

        $this->view('travel/create', [
            'pageTitle'  => 'ขออนุญาตไปราชการ',
            'months'     => $months,
            'today'      => date('Y-m-d'),
            'assignment' => TravelAdmin::assignmentFor((int) $user?->id),
            'delegates'  => TravelAdmin::delegates(),
            'old'        => Session::pull('_old', []),
            'errors'     => Session::pull('_errors', []),
        ]);
    }

    public function store(): void
    {
        $validator = Validator::make($_POST, [
            'subject'     => 'required|string|min:3|max:255',
            'destination' => 'required|string|min:3|max:255',
            'vehicle'     => 'string|max:255',
            'approver_id' => 'integer|gte:1',
        ]);
        $errors = $validator->errors();

        $dates = $this->parseDates($_POST['dates'] ?? []);
        if ($dates['error'] !== null) {
            $errors['dates'] = $dates['error'];
        }

        $upload = DocumentService::check($_FILES['attachment'] ?? []);
        if (!$upload['ok']) {
            $errors['attachment'] = (string) $upload['error'];
        }

        if ($errors !== []) {
            $this->backWithErrors('/travel/requests/create', $errors);
        }

        $override = trim((string) ($_POST['approver_id'] ?? ''));
        $result = (new TravelService())->create([
            'subject'           => trim((string) $_POST['subject']),
            'destination'       => trim((string) $_POST['destination']),
            'vehicle'           => trim((string) ($_POST['vehicle'] ?? '')) ?: null,
            'skip_reviewer'     => isset($_POST['skip_reviewer']),
            'approver_override' => $override !== '' ? (int) $override : null,
            'dates'             => $dates['dates'],
            'attachment'        => $upload['file'],
        ], Auth::user());

        if (!$result['ok']) {
            $this->backWithErrors('/travel/requests/create', ['approver_id' => (string) $result['error']]);
        }

        Session::flash('success', 'ส่งคำขอขออนุญาตไปราชการแล้ว รอเจ้าหน้าที่ตรวจสอบ');
        redirect('/travel/requests/' . $result['id']);
    }

    public function show(string $id): void
    {
        $user = Auth::user();
        $req = TravelRequest::find((int) $id);
        if ($req === null || !TravelService::canView($req, $user)) {
            abort(404);
        }

        $stage = TravelService::STAGES[$req['status']] ?? null;
        $isOwner = (int) $req['user_id'] === $user->id;
        $canAct = false;
        if ($stage !== null && !$isOwner) {
            $canAct = match ($stage['actor']) {
                'clerk'    => TravelAdmin::isClerk($user->id),
                'reviewer' => (int) ($req['reviewer_id'] ?? 0) === $user->id,
                'approver' => (int) $req['approver_id'] === $user->id,
            };
        }

        $this->view('travel/show', [
            'pageTitle' => 'รายละเอียดการขออนุญาตไปราชการ',
            'req'       => $req,
            'dates'     => TravelRequest::dates((int) $id),
            'logs'      => TravelRequest::logs((int) $id),
            'documents' => Document::forRequest('travel', (int) $id),
            'stage'     => $stage,
            'canAct'    => $canAct,
            'isOwner'   => $isOwner,
            'isStaff'   => TravelAdmin::isStaff($user),
        ]);
    }

    public function cancel(string $id): void
    {
        $result = (new TravelService())->cancel((int) $id, Auth::user());
        Session::flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'ยกเลิกคำขอแล้ว' : (string) $result['error']);
        redirect($result['ok'] ? '/travel/requests' : '/travel/requests/' . (int) $id);
    }

    public function decide(string $id): void
    {
        $requestId = (int) $id;
        $decision = $this->input('decision');
        if (!in_array($decision, ['approve', 'reject'], true)) {
            Session::flash('error', 'คำสั่งไม่ถูกต้อง');
            redirect('/travel/requests/' . $requestId);
        }
        $comment = $this->input('remark');
        if (mb_strlen($comment) > 1000) {
            Session::flash('error', 'ความเห็นยาวเกิน 1,000 ตัวอักษร');
            redirect('/travel/requests/' . $requestId);
        }

        $result = (new TravelService())->decide($requestId, $decision, Auth::user(), $comment !== '' ? $comment : null);
        Session::flash(
            $result['ok'] ? 'success' : 'error',
            $result['ok'] ? ($decision === 'approve' ? 'บันทึกความเห็นแล้ว' : 'บันทึกการไม่อนุมัติแล้ว') : (string) $result['error'],
        );
        redirect('/travel/requests/' . $requestId);
    }

    public function report(string $id): void
    {
        $text = $this->input('report_text');
        if ($text === '' || mb_strlen($text) > 2000) {
            Session::flash('error', 'กรุณากรอกรายงานผลไม่เกิน 2,000 ตัวอักษร');
            redirect('/travel/requests/' . (int) $id);
        }
        $result = (new TravelService())->report((int) $id, $text, Auth::user());
        Session::flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'บันทึกรายงานผลการเดินทางแล้ว' : (string) $result['error']);
        redirect('/travel/requests/' . (int) $id);
    }

    public function byDate(): void
    {
        if (!TravelAdmin::isStaff(Auth::user())) {
            abort(403, 'เฉพาะผู้ดูแลงานขออนุญาตไปราชการ');
        }
        $date = (string) ($_GET['date'] ?? date('Y-m-d'));
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $date = date('Y-m-d');
        }

        $this->view('travel/by_date', [
            'pageTitle' => 'รายการไปราชการตามวันที่',
            'date'      => $date,
            'requests'  => TravelRequest::onDate($date),
        ]);
    }

    /** @return array{dates: string[], error: ?string} */
    private function parseDates(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $today = date('Y-m-d');
        $out = [];
        foreach ($raw as $value) {
            $d = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if ($d === false || $d->format('Y-m-d') !== $value) {
                return ['dates' => [], 'error' => 'รูปแบบวันที่ไม่ถูกต้อง'];
            }
            if ($value < $today) {
                return ['dates' => [], 'error' => 'ไม่สามารถเลือกวันที่ย้อนหลังได้'];
            }
            $out[$value] = $value;
        }
        if ($out === []) {
            return ['dates' => [], 'error' => 'กรุณาเลือกวันไปราชการอย่างน้อย 1 วัน'];
        }
        if (count($out) > self::MAX_DAYS) {
            return ['dates' => [], 'error' => 'เลือกวันไปราชการได้ไม่เกิน ' . self::MAX_DAYS . ' วัน'];
        }
        ksort($out);
        return ['dates' => array_values($out), 'error' => null];
    }

    /** Month as rows of 7 cells (Sunday first); empty cells are null. @return array<int, array<int, ?string>> */
    private function weeks(int $year, int $month): array
    {
        $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $cells = array_fill(0, (int) $first->format('w'), null);
        for ($d = 1, $n = (int) $first->format('t'); $d <= $n; $d++) {
            $cells[] = $first->format('Y-m-') . sprintf('%02d', $d);
        }
        while (count($cells) % 7 !== 0) {
            $cells[] = null;
        }
        return array_chunk($cells, 7);
    }
}
