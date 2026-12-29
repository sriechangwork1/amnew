<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class VehicleType extends Model
{
    /** @return array<int, array{id: int, name: string, active: bool}> */
    public static function all(): array
    {
        $rows = self::fetchAll('SELECT id, name, is_active FROM vehicle_types ORDER BY id');
        return array_map(static fn (array $r): array => [
            'id'     => (int) $r['id'],
            'name'   => (string) $r['name'],
            'active' => (bool) $r['is_active'],
        ], $rows);
    }

    public static function insert(string $name): void
    {
        $stmt = self::db()->prepare('INSERT INTO vehicle_types (name) VALUES (:name)');
        $stmt->execute(['name' => $name]);
    }

    public static function toggle(int $id): void
    {
        $stmt = self::db()->prepare('UPDATE vehicle_types SET is_active = 1 - is_active WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
