<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\User;
use App\Models\ZoomAccount;
use App\Models\ZoomBooking;
use App\Services\ZoomService;

final class ZoomBookingController extends Controller
{
    public function index(): void
    {
        $officer = Auth::isOfficer();
        $status = $this->input('status');
        $allowed = ['pending', 'approved', 'rejected', 'cancelled', ...($officer ? ['nolink'] : [])];
        $status = in_array($status, $allowed, true) ? $status : '';
        $this->view('zoom/index', [
            'pageTitle' => 'รายการจอง Zoom', 'filter' => $status, 'isOfficer' => $officer, 'user' => Auth::user(),
            'bookings'  => ZoomBooking::list($officer ? null : Auth::user()->id, $status),
        ]);
    }

    public function schedule(): void
    {
        $date = $this->dateOrNull($_GET['date'] ?? null) ?? date('Y-m-d');
        $this->view('zoom/schedule', ['pageTitle' => 'ตารางการใช้ Zoom', 'date' => $date, 'accounts' => ZoomAccount::all(true), 'bookings' => ZoomBooking::forDay($date)]);
    }

    public function create(): void
    {
        $this->view('zoom/create', [
            'pageTitle' => 'ขอจอง Zoom', 'user' => Auth::user(), 'departments' => User::departments(), 'accounts' => ZoomAccount::all(true),
            'date' => $this->dateOrNull($_GET['date'] ?? null) ?? date('Y-m-d'), 'old' => Session::pull('_old', []), 'errors' => Session::pull('_errors', []),
        ]);
    }

    public function store(): void
    {
        $this->applyPeriod('start', 'end');
        $validator = Validator::make($_POST, [
            'topic' => 'required|string|min:3|max:200', 'purpose' => 'required|in:' . implode(',', config('zoom.purposes')),
            'organization' => 'required|string|max:150', 'phone' => 'required|regex:/^[0-9+() -]{6,30}$/', 'line_id' => 'required|string|max:50',
            'account_id' => 'integer|gte:0', 'date' => 'required|date', 'start' => 'required|time', 'end' => 'required|time',
        ]);
        $errors = $validator->errors();
        if ($errors === [] && $_POST['start'] >= $_POST['end']) {
            $errors['end'] = 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้น';
        } elseif ($errors === [] && "{$_POST['date']} {$_POST['start']}" <= date('Y-m-d H:i')) {
            $errors['date'] = 'เวลาเริ่มประชุมผ่านไปแล้ว กรุณาเลือกวันหรือเวลาอื่น';
        }
        if ($errors !== []) {
            $this->backWithErrors('/zoom/create', $errors);
        }
        $input = [];
        foreach (['topic', 'purpose', 'organization', 'phone', 'line_id', 'date', 'start', 'end'] as $key) {
            $input[$key] = $this->input($key);
        }
        $input['account_id'] = (int) $this->input('account_id', '0');
        $result = (new ZoomService())->create($input, Auth::user());
        if (!$result['ok']) {
            $this->backWithErrors('/zoom/create', [$result['field'] ?? 'date' => $result['error']]);
        }
        Session::flash('success', 'ส่งคำขอจอง Zoom แล้ว รอเจ้าหน้าที่พิจารณา');
        redirect('/zoom/' . $result['id']);
    }

    public function show(string $id): void
    {
        $booking = ZoomBooking::find((int) $id);
        if ($booking === null || !ZoomService::canView($booking, Auth::user())) {
            abort(404);
        }
        $this->view('zoom/show', [
            'pageTitle' => 'รายละเอียดการจอง Zoom', 'b' => $booking, 'isOfficer' => Auth::isOfficer(), 'logs' => ZoomBooking::logs((int) $id),
            'canCancel' => ZoomService::canCancel($booking, Auth::user()), 'ended' => ZoomService::ended($booking),
            'freeAccounts' => Auth::isOfficer() && ZoomService::canMove($booking) ? ZoomAccount::free($booking['date'], $booking['start'], $booking['end'], (int) $id) : [],
            'hasKey' => ZoomService::hasHostKey($booking),
            'canAuto' => ZoomService::canAutoCreate($booking), 'old' => Session::pull('_old', []),
        ]);
    }

    public function approve(string $id): void
    {
        $this->finish((int) $id, (new ZoomService())->approve((int) $id, Auth::user(), $this->remark($id)), 'อนุมัติแล้ว');
    }

    public function reject(string $id): void
    {
        $this->finish((int) $id, (new ZoomService())->reject((int) $id, Auth::user(), $this->remark($id)), 'บันทึกการไม่อนุมัติแล้ว');
    }

    public function createMeeting(string $id): void
    {
        $this->finish((int) $id, (new ZoomService())->createMeeting((int) $id, Auth::user()), 'สร้างห้อง Zoom และส่งลิงก์ให้ผู้จองแล้ว');
    }

    public function saveLink(string $id): void
    {
        $result = (new ZoomService())->saveLink((int) $id, Auth::user(), $this->input('join_url'), $this->input('meeting_id'), $this->input('passcode'));
        if (!$result['ok']) {
            Session::put('_old', ['join_url' => $this->input('join_url'), 'meeting_id' => $this->input('meeting_id'), 'passcode' => $this->input('passcode')]);
        }
        $this->finish((int) $id, $result, 'บันทึกลิงก์และส่งให้ผู้จองแล้ว');
    }

    public function move(string $id): void
    {
        $this->finish((int) $id, (new ZoomService())->move((int) $id, Auth::user(), (int) $this->input('account_id', '0')), 'เปลี่ยนบัญชี Zoom แล้ว');
    }

    public function hostKey(string $id): void
    {
        $this->finish((int) $id, (new ZoomService())->issueHostKey((int) $id, Auth::user()), 'ได้ Host Key แล้ว');
    }

    public function cancel(string $id): void
    {
        $this->finish((int) $id, (new ZoomService())->cancel((int) $id, Auth::user()), 'ยกเลิกการจองแล้ว');
    }

    private function remark(string $id): ?string
    {
        $remark = $this->input('remark');
        if (mb_strlen($remark) > 500) {
            Session::flash('error', 'หมายเหตุยาวเกิน 500 ตัวอักษร');
            redirect('/zoom/' . (int) $id);
        }
        return $remark !== '' ? $remark : null;
    }

    /** @param array{ok: bool, error?: string, warning?: string} $result */
    private function finish(int $id, array $result, string $done): never
    {
        if ($result['ok'] && !isset($result['warning'])) {
            Session::flash('success', $done);
        } else {
            Session::flash('error', $result['warning'] ?? $result['error']);
        }
        redirect('/zoom/' . $id);
    }
}
