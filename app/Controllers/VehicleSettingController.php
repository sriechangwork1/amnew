<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Models\VehiclePermission;

final class VehicleSettingController extends Controller
{
    private const PATH = '/vehicles/settings';

    public function index(): void
    {
        $this->view('vehicle/settings', [
            'pageTitle' => 'ตั้งค่ายานพาหนะ',
            'vehicles'  => Vehicle::all(),
            'types'     => VehicleType::all(),
            'drivers'   => Driver::all(),
            'staff'     => VehiclePermission::matrix(),
            'roles'     => VehiclePermission::ROLE_LABELS,
        ]);
    }

    public function storeVehicle(): void
    {
        $validator = Validator::make($_POST, [
            'type_id' => 'required|integer|gte:1',
            'name'    => 'required|string|min:2|max:150',
            'plate'   => 'required|string|min:2|max:30',
            'seats'   => 'required|integer|gte:0|lte:100',
        ]);
        if ($validator->fails()) {
            $this->flashBack($validator->first());
        }

        try {
            Vehicle::insert([
                'type_id' => (int) $_POST['type_id'],
                'name'    => trim((string) $_POST['name']),
                'plate'   => trim((string) $_POST['plate']),
                'seats'   => (int) $_POST['seats'],
            ]);
        } catch (\PDOException $e) {
            $this->flashBack(($e->errorInfo[1] ?? 0) === 1062 ? 'ทะเบียนนี้มีอยู่ในระบบแล้ว' : 'บันทึกพาหนะไม่สำเร็จ');
        }
        $this->done('เพิ่มพาหนะแล้ว');
    }

    public function toggleVehicle(string $id): void
    {
        Vehicle::toggle((int) $id);
        $this->done('เปลี่ยนสถานะพาหนะแล้ว');
    }

    public function storeType(): void
    {
        $validator = Validator::make($_POST, ['name' => 'required|string|min:2|max:100']);
        if ($validator->fails()) {
            $this->flashBack($validator->first());
        }
        try {
            VehicleType::insert(trim((string) $_POST['name']));
        } catch (\PDOException $e) {
            $this->flashBack('ประเภทนี้มีอยู่ในระบบแล้ว');
        }
        $this->done('เพิ่มประเภทยานพาหนะแล้ว');
    }

    public function toggleType(string $id): void
    {
        VehicleType::toggle((int) $id);
        $this->done('เปลี่ยนสถานะประเภทแล้ว');
    }

    public function storeDriver(): void
    {
        $validator = Validator::make($_POST, [
            'full_name' => 'required|string|min:2|max:150',
            'phone'     => 'string|max:30',
        ]);
        if ($validator->fails()) {
            $this->flashBack($validator->first());
        }
        $phone = trim((string) ($_POST['phone'] ?? ''));
        Driver::insert(trim((string) $_POST['full_name']), $phone === '' ? null : $phone);
        $this->done('เพิ่มพนักงานขับรถแล้ว');
    }

    public function toggleDriver(string $id): void
    {
        Driver::toggle((int) $id);
        $this->done('เปลี่ยนสถานะพนักงานขับรถแล้ว');
    }

    public function savePermissions(): void
    {
        $input = is_array($_POST['perm'] ?? null) ? $_POST['perm'] : [];
        $allowed = array_keys(VehiclePermission::ROLE_LABELS);

        foreach (VehiclePermission::matrix() as $person) {
            $raw = $input[$person['id']] ?? [];
            $roles = is_array($raw) ? array_values(array_intersect($raw, $allowed)) : [];
            VehiclePermission::replaceFor($person['id'], $roles);
        }
        $this->done('บันทึกสิทธิ์เจ้าหน้าที่แล้ว');
    }

    /** Success flash, then back to the settings page. */
    private function done(string $message): never
    {
        Session::flash('success', $message);
        redirect(self::PATH);
    }

    /** Error flash, then back to the settings page. */
    private function flashBack(string $message): never
    {
        Session::flash('error', $message);
        redirect(self::PATH);
    }
}
