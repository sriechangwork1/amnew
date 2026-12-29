<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Room extends Model
{
    /** @return array<int, array<string, mixed>> */
    public static function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT id, name, capacity, equipment, is_active FROM rooms';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $rows = self::fetchAll($sql . ' ORDER BY id');
        return array_map(self::hydrate(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        $row = self::fetchOne('SELECT id, name, capacity, equipment, is_active FROM rooms WHERE id = :id', ['id' => $id]);
        return $row === null ? null : self::hydrate($row);
    }

    public static function toggle(int $id): void
    {
        $stmt = self::db()->prepare('UPDATE rooms SET is_active = 1 - is_active WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function hydrate(array $row): array
    {
        return [
            'id'        => (int) $row['id'],
            'name'      => (string) $row['name'],
            'capacity'  => (int) $row['capacity'],
            'equipment' => array_filter(array_map('trim', explode(',', (string) $row['equipment']))),
            'active'    => (bool) $row['is_active'],
        ];
    }
}
