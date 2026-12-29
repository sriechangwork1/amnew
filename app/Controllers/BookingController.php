<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Booking;
use App\Models\Document;
use App\Models\Room;
use App\Services\BookingService;

final class BookingController extends Controller
{
    /** Whitelist of selectable services (never trust raw client values). */
    public const SERVICES = [
        'โปรเจคเตอร์', 'ไมค์ลอย', 'เครื่องเสียง', 'จอ LED',
        'ระบบ Video Conference', 'อาหารว่างและเครื่องดื่ม', 'อาหารกลางวัน',
    ];

    public function calendar(): void
    {
        $date = $this->dateParam($_GET['date'] ?? null);

        $this->view('booking/calendar', [
            'pageTitle' => 'ปฏิทินการใช้ห้องประชุม',
            'date'     => $date,
            'rooms'    => Room::all(),
            'bookings' => Booking::forDay($date),
            'isOfficer'=> Auth::isOfficer(),
            'prev'     => date('Y-m-d', strtotime($date . ' -1 day')),
            'next'     => date('Y-m-d', strtotime($date . ' +1 day')),
            'today'    => date('Y-m-d'),
        ]);
    }

    public function index(): void
    {
        $user = Auth::user();
        $status = $_GET['status'] ?? '';
        $status = in_array($status, ['pending', 'approved', 'rejected', 'cancelled'], true) ? $status : '';

        $this->view('booking/index', [
            'pageTitle' => 'รายการจองห้องประชุม',
            'bookings'  => Booking::list([
                'user_id'   => Auth::isOfficer() ? null : $user?->id,
                'status'    => $status,
                'date_from' => $this->optionalDate($_GET['from'] ?? null),
                'date_to'   => $this->optionalDate($_GET['to'] ?? null),
            ]),
            'filter'    => $status,
            'isOfficer' => Auth::isOfficer(),
            'userId'    => $user?->id,
        ]);
    }

    public function create(): void
    {
        $this->view('booking/create', [
            'pageTitle' => 'ขอจองห้องประชุม',
            'rooms'    => Room::all(true),
            'services' => self::SERVICES,
            'old'      => Session::pull('_old', []),
            'errors'   => Session::pull('_errors', []),
            'date'     => $this->dateParam($_GET['date'] ?? null),
        ]);
    }

    public function store(): void
    {
        $this->applyPeriod('start', 'end');
        $validator = Validator::make($_POST, [
            'room_id'   => 'required|integer|gte:1',
            'date'      => 'required|date',
            'start'     => 'required|time',
            'end'       => 'required|time',
            'purpose'   => 'required|string|min:3|max:255',
            'attendees' => 'required|integer|gte:1|lte:500',
        ]);

        if ($validator->fails()) {
            $this->backWithErrors('/bookings/create', $validator->errors());
        }

        if ($_POST['start'] >= $_POST['end']) {
            $this->backWithErrors('/bookings/create', ['end' => 'เวลาสิ้นสุดต้องมากกว่าเวลาเริ่มต้น']);
        }
        if ($_POST['date'] < date('Y-m-d')) {
            $this->backWithErrors('/bookings/create', ['date' => 'ไม่สามารถจองย้อนหลังได้']);
        }

        $selected = array_values(array_intersect((array) ($_POST['services'] ?? []), self::SERVICES));

        $result = (new BookingService())->create([
            'room_id'   => (int) $_POST['room_id'],
            'date'      => (string) $_POST['date'],
            'start'     => (string) $_POST['start'],
            'end'       => (string) $_POST['end'],
            'purpose'   => (string) $_POST['purpose'],
            'attendees' => (int) $_POST['attendees'],
            'services'  => $selected,
        ], Auth::user());

        if (!$result['ok']) {
            $this->backWithErrors('/bookings/create', ['room_id' => $result['error'] ?? 'ไม่สามารถจองได้']);
        }

        Session::flash('success', 'ส่งคำขอจองห้องประชุมแล้ว รอเจ้าหน้าที่พิจารณา');
        redirect('/bookings');
    }

    public function show(string $id): void
    {
        $booking = Booking::find((int) $id);
        if ($booking === null || (!Auth::isOfficer() && $booking['user_id'] !== Auth::user()?->id)) {
            abort(404);
        }
        $this->view('booking/show', ['pageTitle' => 'รายละเอียดการจอง', 'booking' => $booking, 'isOfficer' => Auth::isOfficer(),
            'documents' => Document::forRequest('booking', $booking['id'])]);
    }

    public function cancel(string $id): void
    {
        $result = (new BookingService())->cancel((int) $id, Auth::user());
        Session::flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'ยกเลิกคำขอจองแล้ว' : (string) $result['error']);
        redirect('/bookings');
    }

    public function approve(string $id): void
    {
        $this->decide((int) $id, 'approve');
    }

    public function reject(string $id): void
    {
        $this->decide((int) $id, 'reject');
    }

    private function decide(int $id, string $decision): void
    {
        $remark = $this->input('remark');
        if (mb_strlen($remark) > 500) {
            Session::flash('error', 'หมายเหตุยาวเกิน 500 ตัวอักษร');
            redirect('/bookings');
        }

        $result = (new BookingService())->decide($id, $decision, Auth::user(), $remark !== '' ? $remark : null);
        if ($result['ok']) {
            Session::flash('success', $decision === 'approve' ? 'อนุมัติการใช้ห้องประชุมแล้ว' : 'บันทึกการไม่อนุมัติแล้ว');
        } else {
            Session::flash('error', (string) $result['error']);
        }
        redirect('/bookings');
    }

    private function dateParam(mixed $value): string
    {
        return $this->optionalDate($value) ?? date('Y-m-d');
    }

    private function optionalDate(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return ($d !== false && $d->format('Y-m-d') === $value) ? $value : null;
    }
}
