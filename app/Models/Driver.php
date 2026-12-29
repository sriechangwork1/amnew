<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class Driver extends Model
{
    /** @return array<int, array{id: int, full_name: string, phone: string, active: bool}> */
    public static function all(bool $activeOnly = false): array
    {
        $sql = 'SELECT id, full_name, phone, is_active FROM drivers' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY id';
        return array_map(self::hydrate(...), self::fetchAll($sql));
    }

    /** @return array{id: int, full_name: string, phone: string, active: bool}|null */
    public static function find(int $id): ?array
    {
        $row = self::fetchOne('SELECT id, full_name, phone, is_active FROM drivers WHERE id = :id', ['id' => $id]);
        return $row === null ? null : self::hydrate($row);
    }

    public static function insert(string $name, ?string $phone): void
    {
        $stmt = self::db()->prepare('INSERT INTO drivers (full_name, phone) VALUES (:name, :phone)');
        $stmt->execute(['name' => $name, 'phone' => $phone]);
    }

    public static function toggle(int $id): void
    {
        $stmt = self::db()->prepare('UPDATE drivers SET is_active = 1 - is_active WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $row @return array{id: int, full_name: string, phone: string, active: bool} */
    private static function hydrate(array $row): array
    {
        return [
            'id'        => (int) $row['id'],
            'full_name' => (string) $row['full_name'],
            'phone'     => (string) ($row['phone'] ?? ''),
            'active'    => (bool) $row['is_active'],
        ];
    }
}
