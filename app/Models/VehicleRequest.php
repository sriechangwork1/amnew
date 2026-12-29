<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;

final class VehicleRequest extends Model
{
    /** Statuses that still hold the vehicle's time slot. */
    public const OPEN_STATUSES = ['pending', 'officer_checked', 'reviewed'];

    private const DETAIL_SELECT = <<<'SQL'
        SELECT q.id, q.user_id, q.vehicle_id, q.destination, q.purpose, q.start_at, q.end_at,
               q.passengers, q.controller_name, q.fuel_source, q.fuel_activity, q.fuel_amount,
               q.self_drive, q.private_car, q.private_plate, q.private_driver, q.driver_id,
               q.status, q.checker_id, q.reviewer_id, q.approver_id, q.remark, q.decided_at, q.created_at,
               v.name AS vehicle_name, v.plate AS vehicle_plate, v.seats AS vehicle_seats, t.name AS type_name,
               u.full_name AS requester_name, u.department AS requester_dept, u.position AS requester_position, u.email AS requester_email,
               d.full_name AS driver_name,
               c.full_name AS checker_name, rv.full_name AS reviewer_name, ap.full_name AS approver_name
        FROM vehicle_requests q
        JOIN vehicles v ON v.id = q.vehicle_id
        JOIN vehicle_types t ON t.id = v.type_id
        JOIN users u ON u.id = q.user_id
        LEFT JOIN drivers d ON d.id = q.driver_id
        LEFT JOIN users c ON c.id = q.checker_id
        LEFT JOIN users rv ON rv.id = q.reviewer_id
        LEFT JOIN users ap ON ap.id = q.approver_id
SQL;

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return self::fetchOne(self::DETAIL_SELECT . ' WHERE q.id = :id', ['id' => $id]);
    }

    /**
     * @param array{user_id?: int|null, status?: string|null} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function list(array $filters = []): array
    {
        $where = [];
        $params = [];
        if (!empty($filters['user_id'])) {
            $where[] = 'q.user_id = :user_id';
            $params['user_id'] = (int) $filters['user_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'q.status = :status';
            $params['status'] = $filters['status'];
        }
        $sql = self::DETAIL_SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY q.start_at DESC LIMIT 500';
        return self::fetchAll($sql, $params);
    }

    /** Approved requests that still have no usage report. @return array<int, array<string, mixed>> */
    public static function awaitingReport(?int $userId): array
    {
        $sql = self::DETAIL_SELECT . " WHERE q.status = 'approved'
                AND NOT EXISTS (SELECT 1 FROM vehicle_reports r WHERE r.request_id = q.id)";
        $params = [];
        if ($userId !== null) {
            $sql .= ' AND q.user_id = :user_id';
            $params['user_id'] = $userId;
        }
        return self::fetchAll($sql . ' ORDER BY q.start_at DESC', $params);
    }

    /** Find a request holding the vehicle in this window. @return array<string, mixed>|null */
    public static function conflict(int $vehicleId, string $start, string $end, ?int $ignoreId = null, bool $approvedOnly = false): ?array
    {
        $statuses = $approvedOnly ? "'approved'" : "'pending','officer_checked','reviewed','approved'";
        return self::fetchOne(
            "SELECT q.id, q.destination, q.start_at, q.end_at FROM vehicle_requests q
              WHERE q.vehicle_id = :vehicle AND q.status IN ({$statuses})
                AND q.start_at < :end_at AND :start_at < q.end_at
                AND (:ignore_a IS NULL OR q.id <> :ignore_b)
              LIMIT 1",
            [
                'vehicle' => $vehicleId, 'start_at' => $start, 'end_at' => $end,
                'ignore_a' => $ignoreId, 'ignore_b' => $ignoreId,
            ],
        );
    }

    /** @param array<string, mixed> $data  Exact column keys only. */
    public static function insert(array $data): int
    {
        $columns = array_keys($data);
        $sql = 'INSERT INTO vehicle_requests (' . implode(', ', $columns) . ')
                VALUES (:' . implode(', :', $columns) . ')';
        self::db()->prepare($sql)->execute($data);
        return (int) self::db()->lastInsertId();
    }

    /** Record one approval step. $column is a fixed stage column, never user input. */
    public static function advance(int $id, string $status, string $column, int $userId, ?int $driverId, bool $final): void
    {
        self::assertStageColumn($column);
        $sql = "UPDATE vehicle_requests
                   SET status = :status, {$column} = :user_id,
                       driver_id = COALESCE(:driver_id, driver_id),
                       decided_at = " . ($final ? 'NOW()' : 'decided_at') . '
                 WHERE id = :id';
        self::db()->prepare($sql)->execute([
            'status' => $status, 'user_id' => $userId, 'driver_id' => $driverId, 'id' => $id,
        ]);
    }

    public static function reject(int $id, string $column, int $userId, string $remark): void
    {
        self::assertStageColumn($column);
        self::db()->prepare("UPDATE vehicle_requests
                SET status = 'rejected', {$column} = :user_id, remark = :remark, decided_at = NOW()
              WHERE id = :id")
            ->execute(['user_id' => $userId, 'remark' => $remark, 'id' => $id]);
    }

    public static function cancel(int $id): void
    {
        self::db()->prepare("UPDATE vehicle_requests SET status = 'cancelled', decided_at = NOW() WHERE id = :id")
            ->execute(['id' => $id]);
    }

    public static function log(int $id, ?int $userId, string $action, ?string $note = null): void
    {
        self::db()->prepare('INSERT INTO vehicle_request_logs (request_id, user_id, action, note)
                             VALUES (:r, :u, :a, :n)')
            ->execute(['r' => $id, 'u' => $userId, 'a' => $action, 'n' => $note]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function logs(int $id): array
    {
        return self::fetchAll(
            'SELECT l.action, l.note, l.created_at, u.full_name
               FROM vehicle_request_logs l LEFT JOIN users u ON u.id = l.user_id
              WHERE l.request_id = :id ORDER BY l.id',
            ['id' => $id],
        );
    }

    public static function openCount(): int
    {
        $in = "'" . implode("','", self::OPEN_STATUSES) . "'";
        $row = self::fetchOne("SELECT COUNT(*) AS c FROM vehicle_requests WHERE status IN ({$in})");
        return (int) ($row['c'] ?? 0);
    }

    /** Vehicles on an approved trip right now. */
    public static function busyVehicleCountNow(): int
    {
        $row = self::fetchOne(
            "SELECT COUNT(DISTINCT vehicle_id) AS c FROM vehicle_requests
              WHERE status = 'approved' AND NOW() BETWEEN start_at AND end_at",
        );
        return (int) ($row['c'] ?? 0);
    }

    /** Approved trips that cover the given day. @return array<int, array<string, mixed>> */
    public static function tripsOn(string $date): array
    {
        return self::fetchAll(
            self::DETAIL_SELECT . " WHERE q.status = 'approved' AND DATE(q.start_at) <= :d1 AND DATE(q.end_at) >= :d2
                ORDER BY q.start_at",
            ['d1' => $date, 'd2' => $date],
        );
    }

    /** Whole calendar days covered by a request, counting both ends. */
    public static function days(string $startAt, string $endAt): int
    {
        return (int) floor((strtotime(substr($endAt, 0, 10)) - strtotime(substr($startAt, 0, 10))) / 86400) + 1;
    }

    /** "ครึ่งวันเช้า", or the number of days. */
    public static function duration(string $startAt, string $endAt): string
    {
        $days = self::days($startAt, $endAt);
        $period = $days === 1 ? period_of(substr($startAt, 11, 5), substr($endAt, 11, 5)) : null;
        return $period !== null && config("periods.{$period}.half") ? config("periods.{$period}.label") : "{$days} วัน";
    }

    private static function assertStageColumn(string $column): void
    {
        if (!in_array($column, ['checker_id', 'reviewer_id', 'approver_id'], true)) {
            throw new InvalidArgumentException('Invalid stage column');
        }
    }
}
