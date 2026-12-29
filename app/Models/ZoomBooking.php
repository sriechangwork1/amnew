<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class ZoomBooking extends Model
{
    private const SELECT = <<<'SQL'
        SELECT b.id, b.account_id, b.user_id, b.topic, b.purpose, b.organization, b.phone, b.line_id,
               b.booking_date AS date, TIME_FORMAT(b.start_time, '%H:%i') AS start, TIME_FORMAT(b.end_time, '%H:%i') AS end,
               b.status, b.remark, b.decided_at, b.join_url, b.meeting_id, b.passcode, b.is_auto, b.created_at,
               z.name AS account_name, z.host_email,
               u.full_name AS requester_name, u.email AS requester_email, a.full_name AS approver_name
          FROM zoom_bookings b
          JOIN zoom_accounts z ON z.id = b.account_id
          JOIN users u ON u.id = b.user_id
     LEFT JOIN users a ON a.id = b.approved_by
SQL;
    private const COLUMNS = ['account_id', 'user_id', 'topic', 'purpose', 'organization', 'phone', 'line_id', 'booking_date', 'start_time', 'end_time'];

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return self::fetchOne(self::SELECT . ' WHERE b.id = :id', ['id' => $id]);
    }

    /** $status may also be "nolink": approved, still ahead, and without a link. @return array<int, array<string, mixed>> */
    public static function list(?int $userId, string $status = ''): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($userId !== null) {
            $where[] = 'b.user_id = :user';
            $params['user'] = $userId;
        }
        if ($status === 'nolink') {
            $where[] = "b.status = 'approved' AND b.join_url IS NULL AND b.booking_date >= CURDATE()";
        } elseif ($status !== '') {
            $where[] = 'b.status = :status';
            $params['status'] = $status;
        }
        return self::fetchAll(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY b.booking_date DESC, b.start_time DESC LIMIT 500', $params);
    }

    /** @return array<int, array<string, mixed>> */
    public static function forDay(string $date): array
    {
        return self::fetchAll(self::SELECT . " WHERE b.booking_date = :d AND b.status IN ('pending','approved') ORDER BY b.start_time", ['d' => $date]);
    }

    /** @param array<string, mixed> $data */
    public static function insert(array $data): int
    {
        if (array_diff(array_keys($data), self::COLUMNS) !== []) {
            throw new \InvalidArgumentException('unknown column');
        }
        $keys = array_keys($data);
        self::db()->prepare('INSERT INTO zoom_bookings (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($data);
        return (int) self::db()->lastInsertId();
    }

    /** False when the booking is no longer pending: someone else was first. */
    public static function decide(int $id, string $status, int $officerId, ?string $remark, int $accountId): bool
    {
        $stmt = self::db()->prepare(
            "UPDATE zoom_bookings SET status = :status, approved_by = :officer, remark = :remark, account_id = :account, decided_at = NOW()
              WHERE id = :id AND status = 'pending'",
        );
        $stmt->execute(['status' => $status, 'officer' => $officerId, 'remark' => $remark, 'account' => $accountId, 'id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public static function cancel(int $id): bool
    {
        $stmt = self::db()->prepare("UPDATE zoom_bookings SET status = 'cancelled' WHERE id = :id AND status IN ('pending','approved')");
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public static function saveLink(int $id, string $url, ?string $meetingId, ?string $passcode, bool $auto): void
    {
        self::db()->prepare('UPDATE zoom_bookings SET join_url = :url, meeting_id = :meeting, passcode = :passcode, is_auto = :auto WHERE id = :id')
            ->execute(['url' => $url, 'meeting' => $meetingId, 'passcode' => $passcode, 'auto' => (int) $auto, 'id' => $id]);
    }

    public static function log(int $id, ?int $userId, string $action, ?string $note = null): void
    {
        self::db()->prepare('INSERT INTO zoom_booking_logs (booking_id, user_id, action, note) VALUES (:b, :u, :a, :n)')
            ->execute(['b' => $id, 'u' => $userId, 'a' => $action, 'n' => $note === null ? null : mb_substr($note, 0, 500)]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function logs(int $id): array
    {
        return self::fetchAll(
            'SELECT l.action, l.note, l.created_at, u.full_name FROM zoom_booking_logs l LEFT JOIN users u ON u.id = l.user_id WHERE l.booking_id = :id ORDER BY l.id',
            ['id' => $id],
        );
    }

    /** Only one request at a time may create, change or delete the meeting of a booking. */
    public static function lockMeeting(int $id): bool
    {
        return (int) self::fetchOne("SELECT GET_LOCK(CONCAT(DATABASE(), '.zoom.', :id), 0) AS ok", ['id' => $id])['ok'] === 1;
    }

    public static function unlockMeeting(int $id): void
    {
        self::fetchOne("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.zoom.', :id)) AS ok", ['id' => $id]);
    }
}
