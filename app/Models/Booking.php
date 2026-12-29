<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Booking extends Model
{
    private const DETAIL_SELECT = <<<'SQL'
        SELECT b.id, b.room_id, b.user_id, b.purpose, b.attendees, b.services,
               b.booking_date, b.start_time, b.end_time, b.status, b.remark,
               b.approved_by, b.decided_at, b.created_at,
               r.name AS room_name, r.capacity AS room_capacity,
               u.full_name AS requester_name, u.department AS requester_dept, u.position AS requester_position, u.email AS requester_email,
               a.full_name AS approver_name
        FROM bookings b
        JOIN rooms r ON r.id = b.room_id
        JOIN users u ON u.id = b.user_id
        LEFT JOIN users a ON a.id = b.approved_by
SQL;

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $row = self::fetchOne(self::DETAIL_SELECT . ' WHERE b.id = :id', ['id' => $id]);
        return $row === null ? null : self::hydrate($row);
    }

    /**
     * @param array{user_id?: int|null, status?: string|null, date_from?: string|null, date_to?: string|null} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function list(array $filters = [], ?int $limit = 500): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['user_id'])) {
            $where[] = 'b.user_id = :user_id';
            $params['user_id'] = (int) $filters['user_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'b.status = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'b.booking_date >= :date_from';
            $params['date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'b.booking_date <= :date_to';
            $params['date_to'] = $filters['date_to'];
        }

        $sql = self::DETAIL_SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY b.booking_date DESC, b.start_time DESC' . ($limit === null ? '' : ' LIMIT ' . $limit);

        return array_map(self::hydrate(...), self::fetchAll($sql, $params));
    }

    /** Approved and pending bookings for one day (calendar view). @return array<int, array<string, mixed>> */
    public static function forDay(string $date): array
    {
        $rows = self::fetchAll(
            self::DETAIL_SELECT . " WHERE b.booking_date = :d AND b.status IN ('pending','approved')
                ORDER BY b.start_time",
            ['d' => $date],
        );
        return array_map(self::hydrate(...), $rows);
    }

    /** Lock a room row to serialize bookings for that room (call inside a transaction). */
    public static function lockRoom(int $roomId): void
    {
        $stmt = self::db()->prepare('SELECT id FROM rooms WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $roomId]);
    }

    /** Find an active booking overlapping the given slot. @return array<string, mixed>|null */
    public static function findConflict(int $roomId, string $date, string $start, string $end, ?int $ignoreId = null, bool $approvedOnly = false): ?array
    {
        $statusSql = $approvedOnly ? "b.status = 'approved'" : "b.status IN ('pending','approved')";
        $row = self::fetchOne(
            "SELECT b.id, b.purpose, b.start_time, b.end_time FROM bookings b
              WHERE b.room_id = :room AND b.booking_date = :d AND {$statusSql}
                AND b.start_time < :end AND :start < b.end_time
                AND (:ignore_a IS NULL OR b.id <> :ignore_b)
              LIMIT 1",
            ['room' => $roomId, 'd' => $date, 'start' => $start, 'end' => $end, 'ignore_a' => $ignoreId, 'ignore_b' => $ignoreId],
        );
        return $row;
    }

    /** @param array<string, mixed> $data */
    public static function insert(array $data): int
    {
        $stmt = self::db()->prepare(
            "INSERT INTO bookings (room_id, user_id, purpose, attendees, services, booking_date, start_time, end_time, status)
             VALUES (:room_id, :user_id, :purpose, :attendees, :services, :booking_date, :start_time, :end_time, 'pending')",
        );
        $stmt->execute($data);
        return (int) self::db()->lastInsertId();
    }

    public static function setStatus(int $id, string $status, ?int $approverId, ?string $remark): void
    {
        $stmt = self::db()->prepare(
            'UPDATE bookings SET status = :status, approved_by = :approver, remark = :remark, decided_at = NOW()
              WHERE id = :id',
        );
        $stmt->execute(['status' => $status, 'approver' => $approverId, 'remark' => $remark, 'id' => $id]);
    }

    public static function log(int $bookingId, ?int $userId, string $action, ?string $note = null): void
    {
        $stmt = self::db()->prepare(
            'INSERT INTO booking_logs (booking_id, user_id, action, note) VALUES (:b, :u, :a, :n)',
        );
        $stmt->execute(['b' => $bookingId, 'u' => $userId, 'a' => $action, 'n' => $note]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function logs(int $bookingId): array
    {
        return self::fetchAll(
            'SELECT l.action, l.note, l.created_at, u.full_name
               FROM booking_logs l LEFT JOIN users u ON u.id = l.user_id
              WHERE l.booking_id = :id ORDER BY l.id',
            ['id' => $bookingId],
        );
    }

    /** @return array<string, int> */
    public static function countByStatus(): array
    {
        $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'cancelled' => 0];
        foreach (self::fetchAll('SELECT status, COUNT(*) AS c FROM bookings GROUP BY status') as $row) {
            $counts[(string) $row['status']] = (int) $row['c'];
        }
        return $counts;
    }

    /** @return array<string, int> date => approved count */
    public static function approvedPerDay(string $from, string $to): array
    {
        $rows = self::fetchAll(
            "SELECT booking_date AS d, COUNT(*) AS c FROM bookings
              WHERE status = 'approved' AND booking_date BETWEEN :f AND :t GROUP BY booking_date",
            ['f' => $from, 't' => $to],
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['d']] = (int) $row['c'];
        }
        return $out;
    }

    /** @return array<int, array{name: string, total: int, minutes: int}> */
    public static function usagePerRoom(string $from, string $to): array
    {
        return array_map(
            static fn (array $r): array => [
                'name'    => (string) $r['name'],
                'total'   => (int) $r['total'],
                'minutes' => (int) $r['minutes'],
            ],
            self::fetchAll(
                "SELECT r.name, COUNT(b.id) AS total,
                        COALESCE(SUM(TIMESTAMPDIFF(MINUTE, b.start_time, b.end_time)), 0) AS minutes
                   FROM rooms r
              LEFT JOIN bookings b ON b.room_id = r.id AND b.status = 'approved'
                                  AND b.booking_date BETWEEN :f AND :t
                  GROUP BY r.id, r.name ORDER BY r.id",
                ['f' => $from, 't' => $to],
            ),
        );
    }

    /** @return array<int, array<string, mixed>> */
    public static function upcomingApproved(int $limit = 6): array
    {
        $limit = max(1, min(50, $limit));
        $rows = self::fetchAll(
            self::DETAIL_SELECT . " WHERE b.status = 'approved' AND b.booking_date >= CURDATE()
                ORDER BY b.booking_date, b.start_time LIMIT {$limit}",
        );
        return array_map(self::hydrate(...), $rows);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function hydrate(array $row): array
    {
        $services = json_decode((string) ($row['services'] ?? '[]'), true);
        return [
            'id'             => (int) $row['id'],
            'room_id'        => (int) $row['room_id'],
            'user_id'        => (int) $row['user_id'],
            'purpose'        => (string) $row['purpose'],
            'attendees'      => (int) $row['attendees'],
            'services'       => is_array($services) ? $services : [],
            'date'           => (string) $row['booking_date'],
            'start'          => substr((string) $row['start_time'], 0, 5),
            'end'            => substr((string) $row['end_time'], 0, 5),
            'status'         => (string) $row['status'],
            'remark'         => $row['remark'] ?? null,
            'approver_name'  => $row['approver_name'] ?? null,
            'decided_at'     => $row['decided_at'] ?? null,
            'created_at'     => (string) $row['created_at'],
            'room_name'      => (string) $row['room_name'],
            'room_capacity'  => (int) $row['room_capacity'],
            'requester_name' => (string) $row['requester_name'],
            'requester_dept' => (string) $row['requester_dept'],
            'requester_position' => (string) $row['requester_position'],
            'requester_email' => (string) ($row['requester_email'] ?? ''),
        ];
    }
}
