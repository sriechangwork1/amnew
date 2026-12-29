<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class VehicleReport extends Model
{
    private const DETAIL_SELECT = <<<'SQL'
        SELECT r.id, r.request_id, r.reporter_id, r.report_date, r.odometer_start, r.odometer_end,
               r.fuel_remaining, r.remark,
               q.user_id AS requester_id, q.destination, q.start_at, q.end_at, q.driver_id,
               v.name AS vehicle_name, v.plate AS vehicle_plate,
               d.full_name AS driver_name, rq.full_name AS requester_name, u.full_name AS reporter_name
        FROM vehicle_reports r
        JOIN vehicle_requests q ON q.id = r.request_id
        JOIN vehicles v ON v.id = q.vehicle_id
        JOIN users rq ON rq.id = q.user_id
        JOIN users u ON u.id = r.reporter_id
        LEFT JOIN drivers d ON d.id = q.driver_id
SQL;

    /** @return array<int, array<string, mixed>> */
    public static function list(?int $requesterId): array
    {
        $sql = self::DETAIL_SELECT . ($requesterId !== null ? ' WHERE q.user_id = :u' : '')
            . ' ORDER BY r.report_date DESC, r.id DESC LIMIT 500';
        return self::fetchAll($sql, $requesterId !== null ? ['u' => $requesterId] : []);
    }

    /** Every report in a date range (export). @return array<int, array<string, mixed>> */
    public static function between(?string $from, ?string $to): array
    {
        return self::fetchAll(
            self::DETAIL_SELECT . ' WHERE r.report_date BETWEEN :f AND :t ORDER BY r.report_date, r.id',
            ['f' => $from ?? '1000-01-01', 't' => $to ?? '9999-12-31'],
        );
    }

    /** @return array<string, mixed>|null */
    public static function findByRequest(int $requestId): ?array
    {
        return self::fetchOne(self::DETAIL_SELECT . ' WHERE r.request_id = :id', ['id' => $requestId]);
    }

    /** @param array<string, mixed> $data  request_id, reporter_id, report_date, odometer_start, odometer_end, fuel_remaining, remark */
    public static function insert(array $data): int
    {
        self::db()->prepare(
            'INSERT INTO vehicle_reports (request_id, reporter_id, report_date, odometer_start, odometer_end, fuel_remaining, remark)
             VALUES (:request_id, :reporter_id, :report_date, :odometer_start, :odometer_end, :fuel_remaining, :remark)',
        )->execute($data);
        return (int) self::db()->lastInsertId();
    }

    /** Total kilometres driven in a date range (dashboard). */
    public static function kmBetween(string $from, string $to): int
    {
        $row = self::fetchOne(
            'SELECT COALESCE(SUM(odometer_end - odometer_start), 0) AS km FROM vehicle_reports
              WHERE report_date BETWEEN :f AND :t',
            ['f' => $from, 't' => $to],
        );
        return (int) ($row['km'] ?? 0);
    }
}
