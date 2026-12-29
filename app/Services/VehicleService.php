<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePermission;
use App\Models\VehicleReport;
use App\Models\VehicleRequest;
use Throwable;

/**
 * Business rules for vehicle requests and usage reports. Creating a request and
 * the final approval lock the vehicle row first, so two requests cannot take the
 * same vehicle for overlapping times.
 */
final class VehicleService
{
    /**
     * Approval chain. Key = current status; value = role that acts, status after
     * the step, and the column that records who acted.
     */
    public const STAGES = [
        'pending'         => ['role' => 'checker',  'next' => 'officer_checked', 'column' => 'checker_id'],
        'officer_checked' => ['role' => 'reviewer', 'next' => 'reviewed',        'column' => 'reviewer_id'],
        'reviewed'        => ['role' => 'approver', 'next' => 'approved',        'column' => 'approver_id'],
    ];

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, id?: int, error?: string}
     */
    public function create(array $input, User $requester): array
    {
        $vehicle = Vehicle::find((int) $input['vehicle_id']);
        if ($vehicle === null || !$vehicle['active']) {
            return $this->fail('พาหนะที่เลือกไม่พร้อมให้บริการ');
        }
        if ($vehicle['seats'] > 0 && (int) $input['passengers'] > $vehicle['seats']) {
            return $this->fail("จำนวนผู้โดยสารเกินที่นั่งของพาหนะ ({$vehicle['seats']} ที่นั่ง)");
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            Vehicle::lock($vehicle['id']);

            $clash = VehicleRequest::conflict($vehicle['id'], $input['start_at'], $input['end_at']);
            if ($clash !== null) {
                $pdo->rollBack();
                return $this->fail('พาหนะคันนี้ถูกขอใช้ในช่วงเวลาดังกล่าวแล้ว (' . request_no((int) $clash['id']) . ')');
            }

            $id = VehicleRequest::insert([
                'user_id'         => $requester->id,
                'vehicle_id'      => $vehicle['id'],
                'destination'     => $input['destination'],
                'purpose'         => $input['purpose'],
                'start_at'        => $input['start_at'],
                'end_at'          => $input['end_at'],
                'passengers'      => (int) $input['passengers'],
                'controller_name' => $input['controller_name'],
                'fuel_source'     => $input['fuel_source'],
                'fuel_activity'   => $input['fuel_activity'],
                'fuel_amount'     => $input['fuel_amount'],
                'self_drive'      => $input['self_drive'] ? 1 : 0,
                'private_car'     => $input['private_car'] ? 1 : 0,
                'private_plate'   => $input['private_plate'],
                'private_driver'  => $input['private_driver'],
            ]);
            VehicleRequest::log($id, $requester->id, 'created');
            if ($input['attachment'] !== null) {
                (new DocumentService())->attach($input['attachment'], 'vehicle', $id, 'attachment', $requester->id);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $this->finishStep($id, $requester, final: false, newRequest: true);
        return ['ok' => true, 'id' => $id];
    }

    /**
     * One approval step by the person whose role matches the request's current stage.
     * @return array{ok: bool, error?: string}
     */
    public function decide(int $id, string $decision, User $user, ?string $remark, ?int $driverId): array
    {
        $req = VehicleRequest::find($id);
        if ($req === null) {
            return $this->fail('ไม่พบคำขอใช้ยานพาหนะ');
        }
        $stage = self::STAGES[$req['status']] ?? null;
        if ($stage === null) {
            return $this->fail('คำขอนี้ดำเนินการเสร็จสิ้นแล้ว');
        }
        if ((int) $req['user_id'] === $user->id) {
            return $this->fail('ไม่สามารถพิจารณาคำขอของตนเองได้');
        }
        if (!VehiclePermission::has($user->id, $stage['role'])) {
            return $this->fail('คำขอนี้อยู่ในขั้นตอนของผู้ที่มีสิทธิ์เท่านั้น');
        }

        if ($decision === 'reject') {
            if ($remark === null) {
                return $this->fail('กรุณาระบุเหตุผลในการไม่อนุมัติ');
            }
            VehicleRequest::reject($id, $stage['column'], $user->id, $remark);
            VehicleRequest::log($id, $user->id, 'rejected', $remark);
            $this->finishStep($id, $user, final: true);
            return ['ok' => true];
        }

        // Driver is assigned at the checker stage unless the requester drives or uses a private car.
        $driver = $req['driver_id'] !== null ? (int) $req['driver_id'] : null;
        if ($stage['role'] === 'checker' && !$req['self_drive'] && !$req['private_car']) {
            if ($driverId === null) {
                return $this->fail('กรุณาเลือกพนักงานขับรถ');
            }
            $candidate = Driver::find($driverId);
            if ($candidate === null || !$candidate['active']) {
                return $this->fail('พนักงานขับรถที่เลือกไม่พร้อมให้บริการ');
            }
            $driver = $driverId;
        }

        $final = $stage['next'] === 'approved';
        $vehicleId = (int) $req['vehicle_id'];
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            if ($final) {
                Vehicle::lock($vehicleId);
                $clash = VehicleRequest::conflict($vehicleId, $req['start_at'], $req['end_at'], $id, true);
                if ($clash !== null) {
                    $pdo->rollBack();
                    return $this->fail('อนุมัติไม่ได้ เนื่องจากพาหนะคันนี้ซ้ำกับ ' . request_no((int) $clash['id']) . ' ที่อนุมัติแล้ว');
                }
            }
            VehicleRequest::advance($id, $stage['next'], $stage['column'], $user->id, $driver, $final);
            VehicleRequest::log($id, $user->id, $final ? 'approved' : 'forwarded', $remark);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->finishStep($id, $user, $final);
        return ['ok' => true];
    }

    /** @return array{ok: bool, error?: string} */
    public function cancel(int $id, User $user): array
    {
        $req = VehicleRequest::find($id);
        if ($req === null || (int) $req['user_id'] !== $user->id) {
            return $this->fail('ไม่พบคำขอใช้ยานพาหนะ');
        }
        if ($req['status'] !== 'pending') {
            return $this->fail('ยกเลิกได้เฉพาะคำขอที่ยังไม่ได้รับการตรวจสอบ');
        }
        VehicleRequest::cancel($id);
        VehicleRequest::log($id, $user->id, 'cancelled');
        return ['ok' => true];
    }

    /**
     * Usage report for an approved request.
     * @param array{request_id: int, report_date: string, odometer_start: int, odometer_end: int, fuel_remaining: string, remark: ?string, photos: array<int, array{tmp: string, name: string, mime: string}>} $input
     * @return array{ok: bool, error?: string}
     */
    public function report(array $input, User $user): array
    {
        $req = VehicleRequest::find($input['request_id']);
        if ($req === null) {
            return $this->fail('ไม่พบคำขอใช้ยานพาหนะ');
        }
        if ((int) $req['user_id'] !== $user->id && !VehiclePermission::isStaff($user)) {
            return $this->fail('ไม่มีสิทธิ์บันทึกรายงานของคำขอนี้');
        }
        if ($req['status'] !== 'approved') {
            return $this->fail('บันทึกรายงานได้เฉพาะคำขอที่อนุมัติแล้ว');
        }
        if (VehicleReport::findByRequest($input['request_id']) !== null) {
            return $this->fail('คำขอนี้มีรายงานการใช้งานแล้ว');
        }
        if ($input['odometer_end'] < $input['odometer_start']) {
            return $this->fail('เลขไมล์เมื่อสิ้นสุดต้องไม่น้อยกว่าเลขไมล์เมื่อเริ่มเดินทาง');
        }
        $last = Vehicle::lastOdometer((int) $req['vehicle_id']);
        if ($last !== null && $input['odometer_start'] < $last) {
            return $this->fail("เลขไมล์เริ่มต้นต่ำกว่าการบันทึกล่าสุดของพาหนะ ({$last} กม.)");
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            VehicleReport::insert([
                'request_id'     => $input['request_id'],
                'reporter_id'    => $user->id,
                'report_date'    => $input['report_date'],
                'odometer_start' => $input['odometer_start'],
                'odometer_end'   => $input['odometer_end'],
                'fuel_remaining' => $input['fuel_remaining'],
                'remark'         => $input['remark'],
            ]);
            VehicleRequest::log($input['request_id'], $user->id, 'reported');
            foreach ($input['photos'] as $photo) {
                (new DocumentService())->attach($photo, 'vehicle', $input['request_id'], 'odometer_photo', $user->id);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        (new DocumentService())->syncRequest('vehicle', $input['request_id']);
        return ['ok' => true];
    }

    /** PDF, Drive and email after a step has been committed. */
    private function finishStep(int $id, User $user, bool $final, bool $newRequest = false): void
    {
        $req = VehicleRequest::find($id);
        if ($final || $newRequest) {
            (new FormService())->vehicle($req, $user->id);
            (new DocumentService())->syncRequest('vehicle', $id);
        }
        if ($final) {
            (new MailService())->vehicleDecided($req);
            return;
        }
        $ids = VehiclePermission::userIds(self::STAGES[$req['status']]['role']);
        (new MailService())->stageWaiting(request_no($id), 'ขอใช้ยานพาหนะ', '/vehicles/requests/' . $id, array_diff($ids, [(int) $req['user_id']]));
    }

    /** @return array{ok: bool, error: string} */
    private function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message];
    }
}
