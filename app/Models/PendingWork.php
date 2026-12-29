<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** Dashboard counts: what waits for this user, and which of this user's requests are still open. */
final class PendingWork extends Model
{
    /** @return array{todo: array<int, array{label: string, count: int, url: string}>, mine: array<int, array{label: string, count: int, url: string}>} */
    public static function forUser(User $user): array
    {
        $id = $user->id;
        $todo = [
            ['อนุมัติห้องประชุม', $user->role === 'officer' ? self::count("bookings WHERE status = 'pending'") : 0, '/bookings?status=pending'],
            ['อนุมัติจอง Zoom', $user->role === 'officer' ? self::count("zoom_bookings WHERE status = 'pending'") : 0, '/zoom?status=pending'],
            ['ใส่ลิงก์ Zoom', $user->role === 'officer' ? self::count("zoom_bookings WHERE status = 'approved' AND join_url IS NULL AND booking_date >= CURDATE()") : 0, '/zoom?status=nolink'],
            ['พิจารณายานพาหนะ', self::count(
                "vehicle_requests q JOIN vehicle_permissions p ON p.user_id = :a AND
                   ((q.status = 'pending' AND p.role = 'checker') OR (q.status = 'officer_checked' AND p.role = 'reviewer') OR (q.status = 'reviewed' AND p.role = 'approver'))
                  WHERE q.user_id <> :b",
                ['a' => $id, 'b' => $id],
            ), '/vehicles/requests'],
            ['พิจารณาไปราชการ', self::count(
                "travel_requests q WHERE q.user_id <> :a AND ((q.status = 'submitted' AND EXISTS (SELECT 1 FROM travel_staff s WHERE s.user_id = :b))
                    OR (q.status = 'clerk_checked' AND q.reviewer_id = :c) OR (q.status = 'reviewed' AND q.approver_id = :d))",
                ['a' => $id, 'b' => $id, 'c' => $id, 'd' => $id],
            ), '/travel/requests'],
            ['ตรวจสอบใบลา', self::count(
                "leave_requests q WHERE q.status = 'submitted' AND q.user_id <> :a AND EXISTS (SELECT 1 FROM leave_staff s WHERE s.user_id = :b)",
                ['a' => $id, 'b' => $id],
            ), '/leave/checker'],
            ['ให้ความเห็นชอบใบลา', self::count("leave_requests WHERE status = 'checked' AND reviewer_id = :a", ['a' => $id]), '/leave/reviewer'],
            ['อนุมัติใบลา', self::count("leave_requests WHERE status = 'reviewed' AND approver_id = :a", ['a' => $id]), '/leave/grant'],
            ['ยืนยันรับมอบงาน', self::count("leave_requests WHERE status = 'submitted' AND handover_id = :a AND handover_confirmed = 0", ['a' => $id]), '/leave/handover'],
        ];
        $mine = [
            ['จองห้องประชุม', self::count("bookings WHERE status = 'pending' AND user_id = :a", ['a' => $id]), '/bookings'],
            ['จอง Zoom', self::count("zoom_bookings WHERE status = 'pending' AND user_id = :a", ['a' => $id]), '/zoom'],
            ['ยานพาหนะ', self::count("vehicle_requests WHERE status IN ('pending','officer_checked','reviewed') AND user_id = :a", ['a' => $id]), '/vehicles/requests'],
            ['ไปราชการ', self::count("travel_requests WHERE status IN ('submitted','clerk_checked','reviewed') AND user_id = :a", ['a' => $id]), '/travel/requests'],
            ['การลา', self::count("leave_requests WHERE status IN ('submitted','checked','reviewed') AND user_id = :a", ['a' => $id]), '/leave/requests'],
        ];
        $shape = static fn (array $rows): array => array_values(array_map(
            static fn (array $r): array => ['label' => $r[0], 'count' => $r[1], 'url' => $r[2]],
            array_filter($rows, static fn (array $r): bool => $r[1] > 0),
        ));
        return ['todo' => $shape($todo), 'mine' => $shape($mine)];
    }

    /** @param array<string, int> $params */
    private static function count(string $from, array $params = []): int
    {
        return (int) self::fetchOne('SELECT COUNT(*) AS c FROM ' . $from, $params)['c'];
    }
}
