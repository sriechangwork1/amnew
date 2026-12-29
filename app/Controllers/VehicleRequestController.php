<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Document;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Models\VehiclePermission;
use App\Models\VehicleReport;
use App\Models\VehicleRequest;
use App\Services\DocumentService;
use App\Services\VehicleService;

final class VehicleRequestController extends Controller
{
    /** Whitelist of fuel sources (value => label). */
    public const FUEL_SOURCES = [
        'none'    => 'ไม่ขอใช้งบเชื้อเพลิงกลาง สพท.',
        'central' => 'ขอใช้จากงบเชื้อเพลิงกลางของ สพท.',
        'project' => 'ขอใช้จากงบเชื้อเพลิงจากโครงการ',
    ];

    private const STATUSES = ['pending', 'officer_checked', 'reviewed', 'approved', 'rejected', 'cancelled'];

    public function index(): void
    {
        $user = Auth::user();
        $isStaff = VehiclePermission::isStaff($user);
        $status = (string) ($_GET['status'] ?? '');
        $status = in_array($status, self::STATUSES, true) ? $status : '';

        $this->view('vehicle/request_index', [
            'pageTitle' => 'ขอใช้ยานพาหนะ',
            'requests'  => VehicleRequest::list([
                'user_id' => $isStaff ? null : $user?->id,
                'status'  => $status,
            ]),
            'filter'  => $status,
            'isStaff' => $isStaff,
        ]);
    }

    public function create(): void
    {
        $this->view('vehicle/request_create', [
            'pageTitle'  => 'ขอใช้ยานพาหนะ',
            'vehicles'   => Vehicle::all(true),
            'fuelSources' => self::FUEL_SOURCES,
            'old'        => Session::pull('_old', []),
            'errors'     => Session::pull('_errors', []),
        ]);
    }

    public function store(): void
    {
        if ($this->applyPeriod('start_time', 'end_time')['half'] ?? false) {
            $_POST['end_date'] = $_POST['start_date'] ?? ''; // half a day never spans two dates
        }
        $p = static fn (string $key): string => trim((string) ($_POST[$key] ?? ''));

        $validator = Validator::make($_POST, [
            'vehicle_id'      => 'required|integer|gte:1',
            'destination'     => 'required|string|min:3|max:255',
            'purpose'         => 'required|string|min:3|max:255',
            'start_date'      => 'required|date',
            'start_time'      => 'required|time',
            'end_date'        => 'required|date',
            'end_time'        => 'required|time',
            'passengers'      => 'integer|gte:0|lte:100',
            'controller_name' => 'required|string|min:2|max:150',
            'fuel_source'     => 'required|in:none,central,project',
            'fuel_activity'   => 'string|max:255',
            'fuel_amount'     => 'string|max:12',
            'private_plate'   => 'string|max:30',
            'private_driver'  => 'string|max:150',
        ]);
        $errors = $validator->errors();

        $startAt = $p('start_date') . ' ' . $p('start_time') . ':00';
        $endAt = $p('end_date') . ' ' . $p('end_time') . ':00';
        if ($errors === []) {
            if ($startAt >= $endAt) {
                $errors['end_time'] = 'วันและเวลาสิ้นสุดต้องมากกว่าวันและเวลาเริ่มต้น';
            }
            if ($p('start_date') < date('Y-m-d')) {
                $errors['start_date'] = 'ไม่สามารถขอใช้ยานพาหนะย้อนหลังได้';
            }
        }

        $fuel = $p('fuel_source');
        $activity = $p('fuel_activity');
        $amount = $p('fuel_amount');
        if ($fuel === 'project') {
            if ($activity === '') {
                $errors['fuel_activity'] = 'กรุณาระบุกิจกรรม';
            }
            if (preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount) !== 1) {
                $errors['fuel_amount'] = 'กรุณาระบุจำนวนเงินเป็นตัวเลข';
            }
        }

        $privateCar = isset($_POST['private_car']);
        if ($privateCar) {
            if ($p('private_plate') === '') {
                $errors['private_plate'] = 'กรุณาระบุหมายเลขทะเบียนรถส่วนตัว';
            }
            if ($p('private_driver') === '') {
                $errors['private_driver'] = 'กรุณาระบุชื่อผู้ขับรถ';
            }
        }

        $upload = DocumentService::check($_FILES['attachment'] ?? []);
        if (!$upload['ok']) {
            $errors['attachment'] = (string) $upload['error'];
        }

        if ($errors !== []) {
            $this->backWithErrors('/vehicles/requests/create', $errors);
        }

        $result = (new VehicleService())->create([
            'vehicle_id'      => (int) $p('vehicle_id'),
            'destination'     => $p('destination'),
            'purpose'         => $p('purpose'),
            'start_at'        => $startAt,
            'end_at'          => $endAt,
            'passengers'      => (int) ($p('passengers') ?: 0),
            'controller_name' => $p('controller_name'),
            'fuel_source'     => $fuel,
            'fuel_activity'   => $fuel === 'project' ? $activity : null,
            'fuel_amount'     => $fuel === 'project' ? $amount : null,
            'self_drive'      => isset($_POST['self_drive']),
            'private_car'     => $privateCar,
            'private_plate'   => $privateCar ? $p('private_plate') : null,
            'private_driver'  => $privateCar ? $p('private_driver') : null,
            'attachment'      => $upload['file'],
        ], Auth::user());

        if (!$result['ok']) {
            $this->backWithErrors('/vehicles/requests/create', ['vehicle_id' => (string) $result['error']]);
        }

        Session::flash('success', 'ส่งคำขอใช้ยานพาหนะแล้ว รอเจ้าหน้าที่ตรวจสอบ');
        redirect('/vehicles/requests/' . $result['id']);
    }

    public function show(string $id): void
    {
        $user = Auth::user();
        $req = VehicleRequest::find((int) $id);
        $isOwner = $req !== null && (int) $req['user_id'] === $user?->id;
        $isStaff = VehiclePermission::isStaff($user);
        if ($req === null || (!$isOwner && !$isStaff)) {
            abort(404);
        }

        $stage = VehicleService::STAGES[$req['status']] ?? null;
        $canAct = $stage !== null && !$isOwner && VehiclePermission::has((int) $user?->id, $stage['role']);

        $this->view('vehicle/request_show', [
            'pageTitle' => 'รายละเอียดคำขอใช้ยานพาหนะ',
            'req'       => $req,
            'logs'      => VehicleRequest::logs((int) $id),
            'documents' => Document::forRequest('vehicle', (int) $id),
            'report'    => VehicleReport::findByRequest((int) $id),
            'drivers'   => Driver::all(true),
            'stage'     => $stage,
            'canAct'    => $canAct,
            'needsDriver' => $stage !== null && $stage['role'] === 'checker' && !$req['self_drive'] && !$req['private_car'],
            'isOwner'   => $isOwner,
            'isStaff'   => $isStaff,
        ]);
    }

    public function cancel(string $id): void
    {
        $result = (new VehicleService())->cancel((int) $id, Auth::user());
        Session::flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'ยกเลิกคำขอใช้ยานพาหนะแล้ว' : (string) $result['error']);
        redirect($result['ok'] ? '/vehicles/requests' : '/vehicles/requests/' . (int) $id);
    }

    public function decide(string $id): void
    {
        $requestId = (int) $id;
        $decision = $this->input('decision');
        if (!in_array($decision, ['approve', 'reject'], true)) {
            Session::flash('error', 'คำสั่งไม่ถูกต้อง');
            redirect('/vehicles/requests/' . $requestId);
        }

        $remark = $this->input('remark');
        if (mb_strlen($remark) > 500) {
            Session::flash('error', 'หมายเหตุยาวเกิน 500 ตัวอักษร');
            redirect('/vehicles/requests/' . $requestId);
        }

        $driverRaw = $this->input('driver_id');
        $driverId = ctype_digit($driverRaw) ? (int) $driverRaw : null;

        $result = (new VehicleService())->decide(
            $requestId,
            $decision,
            Auth::user(),
            $remark !== '' ? $remark : null,
            $driverId,
        );

        if ($result['ok']) {
            Session::flash('success', $decision === 'approve' ? 'บันทึกการพิจารณาแล้ว' : 'บันทึกการไม่อนุมัติแล้ว');
        } else {
            Session::flash('error', (string) $result['error']);
        }
        redirect('/vehicles/requests/' . $requestId);
    }
}
