<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use RuntimeException;
use Throwable;

/**
 * Business rules for room bookings. All writes that can race (creating and
 * approving) lock the room row first, so overlapping requests are serialized.
 */
final class BookingService
{
    /**
     * @param array{room_id:int, date:string, start:string, end:string, purpose:string, attendees:int, services:array<int,string>} $input
     * @return array{ok: bool, id?: int, error?: string}
     */
    public function create(array $input, User $requester): array
    {
        $room = Room::find($input['room_id']);
        if ($room === null || !$room['active']) {
            return ['ok' => false, 'error' => 'ห้องประชุมที่เลือกไม่พร้อมให้บริการ'];
        }
        if ($input['attendees'] > $room['capacity']) {
            return ['ok' => false, 'error' => "จำนวนผู้เข้าประชุมเกินความจุของห้อง ({$room['capacity']} คน)"];
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            Booking::lockRoom($input['room_id']);

            $clash = Booking::findConflict($input['room_id'], $input['date'], $input['start'], $input['end']);
            if ($clash !== null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => "ช่วงเวลานี้ซ้ำกับ \"{$clash['purpose']}\" กรุณาเลือกเวลาอื่น"];
            }

            $id = Booking::insert([
                'room_id'      => $input['room_id'],
                'user_id'      => $requester->id,
                'purpose'      => $input['purpose'],
                'attendees'    => $input['attendees'],
                'services'     => json_encode(array_values($input['services']), JSON_UNESCAPED_UNICODE),
                'booking_date' => $input['date'],
                'start_time'   => $input['start'] . ':00',
                'end_time'     => $input['end'] . ':00',
            ]);
            Booking::log($id, $requester->id, 'created');

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $this->storeForm($id, $requester);
        return ['ok' => true, 'id' => $id];
    }

    /** @return array{ok: bool, error?: string} */
    public function decide(int $bookingId, string $decision, User $officer, ?string $remark): array
    {
        $booking = Booking::find($bookingId);
        if ($booking === null) {
            return ['ok' => false, 'error' => 'ไม่พบรายการจอง'];
        }
        if ($booking['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'รายการนี้ได้รับการพิจารณาแล้ว'];
        }
        if ($decision === 'reject' && ($remark === null || $remark === '')) {
            return ['ok' => false, 'error' => 'กรุณาระบุเหตุผลในการไม่อนุมัติ'];
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            Booking::lockRoom($booking['room_id']);

            if ($decision === 'approve') {
                $clash = Booking::findConflict(
                    $booking['room_id'], $booking['date'], $booking['start'], $booking['end'],
                    $bookingId, approvedOnly: true,
                );
                if ($clash !== null) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => "อนุมัติไม่ได้ เนื่องจากซ้ำกับ \"{$clash['purpose']}\" ที่อนุมัติแล้ว"];
                }
            }

            $status = $decision === 'approve' ? 'approved' : 'rejected';
            Booking::setStatus($bookingId, $status, $officer->id, $remark ?: null);
            Booking::log($bookingId, $officer->id, $status, $remark ?: null);

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->storeForm($bookingId, $officer);
        (new MailService())->bookingDecided(Booking::find($bookingId) ?? $booking);
        return ['ok' => true];
    }

    private function storeForm(int $id, User $user): void
    {
        (new FormService())->booking(Booking::find($id), $user->id);
        (new DocumentService())->syncRequest('booking', $id);
    }

    /** @return array{ok: bool, error?: string} */
    public function cancel(int $bookingId, User $user): array
    {
        $booking = Booking::find($bookingId);
        if ($booking === null || ($booking['user_id'] !== $user->id && $user->role !== 'officer')) {
            return ['ok' => false, 'error' => 'ไม่พบรายการจอง'];
        }
        if ($booking['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'ยกเลิกได้เฉพาะรายการที่ยังรออนุมัติ'];
        }
        Booking::setStatus($bookingId, 'cancelled', null, null);
        Booking::log($bookingId, $user->id, 'cancelled');
        return ['ok' => true];
    }
}
