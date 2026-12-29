<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Vehicle extends Model
{
    private const SELECT = 'SELECT v.id, v.type_id, v.name, v.plate, v.seats, v.is_active, t.name AS type_name
        FROM vehicles v JOIN vehicle_types t ON t.id = v.type_id';

    /** @return array<int, array<string, mixed>> */
    public static function all(bool $activeOnly = false): array
    {
        $sql = self::SELECT . ($activeOnly ? ' WHERE v.is_active = 1' : '') . ' ORDER BY v.id';
        return array_map(self::hydrate(...), self::fetchAll($sql));
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $row = self::fetchOne(self::SELECT . ' WHERE v.id = :id', ['id' => $id]);
        return $row === null ? null : self::hydrate($row);
    }

    /** @param array{type_id: int, name: string, plate: string, seats: int} $data */
    public static function insert(array $data): void
    {
        $stmt = self::db()->prepare(
            'INSERT INTO vehicles (type_id, name, plate, seats) VALUES (:type_id, :name, :plate, :seats)',
        );
        $stmt->execute($data);
    }

    public static function toggle(int $id): void
    {
        $stmt = self::db()->prepare('UPDATE vehicles SET is_active = 1 - is_active WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /** Serialize bookings of one vehicle (call inside a transaction). */
    public static function lock(int $id): void
    {
        $stmt = self::db()->prepare('SELECT id FROM vehicles WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
    }

    /** Highest odometer reading recorded for this vehicle, or null if none yet. */
    public static function lastOdometer(int $vehicleId): ?int
    {
        $row = self::fetchOne(
            'SELECT MAX(r.odometer_end) AS m FROM vehicle_reports r
               JOIN vehicle_requests q ON q.id = r.request_id WHERE q.vehicle_id = :v',
            ['v' => $vehicleId],
        );
        return $row === null || $row['m'] === null ? null : (int) $row['m'];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function hydrate(array $row): array
    {
        return [
            'id'        => (int) $row['id'],
            'type_id'   => (int) $row['type_id'],
            'type_name' => (string) $row['type_name'],
            'name'      => (string) $row['name'],
            'plate'     => (string) $row['plate'],
            'seats'     => (int) $row['seats'],
            'active'    => (bool) $row['is_active'],
        ];
    }
}
