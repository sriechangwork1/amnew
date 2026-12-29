<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Vehicle;
use App\Models\VehiclePermission;
use App\Models\VehicleReport;
use App\Models\VehicleRequest;
use App\Services\DocumentService;
use App\Services\VehicleService;

final class VehicleReportController extends Controller
{
    public function index(): void
    {
        $user = Auth::user();
        $isStaff = VehiclePermission::isStaff($user);

        $this->view('vehicle/report_index', [
            'pageTitle' => 'รายงานการใช้ยานพาหนะ',
            'isStaff'   => $isStaff,
            'reports'   => VehicleReport::list($isStaff ? null : $user?->id),
        ]);
    }

    public function create(): void
    {
        $user = Auth::user();
        $isStaff = VehiclePermission::isStaff($user);
        $requests = VehicleRequest::awaitingReport($isStaff ? null : $user?->id);

        $selectedId = (int) ($_GET['request_id'] ?? 0);
        $selected = null;
        foreach ($requests as $row) {
            if ((int) $row['id'] === $selectedId) {
                $selected = $row;
                break;
            }
        }

        if ($selected === null && $requests !== []) {
            $selected = $requests[0];
        }

        $this->view('vehicle/report_create', [
            'pageTitle'  => 'บันทึกรายงานการใช้ยานพาหนะ',
            'requests'   => $requests,
            'selected'   => $selected,
            'lastOdometer' => $selected !== null ? Vehicle::lastOdometer((int) $selected['vehicle_id']) : null,
            'old'        => Session::pull('_old', []),
            'errors'     => Session::pull('_errors', []),
        ]);
    }

    public function store(): void
    {
        $validator = Validator::make($_POST, [
            'request_id'     => 'required|integer|gte:1',
            'report_date'    => 'required|date',
            'odometer_start' => 'required|integer|gte:0|lte:9999999',
            'odometer_end'   => 'required|integer|gte:0|lte:9999999',
            'fuel_remaining' => 'required|regex:/^\d{1,4}(\.\d{1,2})?$/',
            'remark'         => 'string|max:500',
        ]);
        $errors = $validator->errors();
        $photos = [];
        foreach (['photo_start', 'photo_end'] as $field) {
            $upload = DocumentService::check($_FILES[$field] ?? [], imagesOnly: true);
            if (!$upload['ok']) {
                $errors[$field] = (string) $upload['error'];
            } elseif ($upload['file'] !== null) {
                $photos[] = $upload['file'];
            }
        }
        if ($errors !== []) {
            $this->backWithErrors('/vehicles/reports/create?request_id=' . (int) ($_POST['request_id'] ?? 0), $errors);
        }

        $result = (new VehicleService())->report([
            'request_id'     => (int) $_POST['request_id'],
            'report_date'    => (string) $_POST['report_date'],
            'odometer_start' => (int) $_POST['odometer_start'],
            'odometer_end'   => (int) $_POST['odometer_end'],
            'fuel_remaining' => (string) $_POST['fuel_remaining'],
            'remark'         => trim((string) ($_POST['remark'] ?? '')) ?: null,
            'photos'         => $photos,
        ], Auth::user());

        if (!$result['ok']) {
            $this->backWithErrors('/vehicles/reports/create?request_id=' . (int) $_POST['request_id'], ['request_id' => (string) $result['error']]);
        }

        Session::flash('success', 'บันทึกรายงานการใช้ยานพาหนะแล้ว');
        redirect('/vehicles/reports');
    }
}
