<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** A Zoom host. One row holds one meeting at a time. */
final class ZoomAccount extends Model
{
    /** @return array<int, array<string, mixed>> */
    public static function all(bool $activeOnly = false): array
    {
        return self::fetchAll('SELECT id, name, host_email, is_active FROM zoom_accounts' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY id');
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return self::fetchOne('SELECT id, name, host_email, is_active FROM zoom_accounts WHERE id = :id', ['id' => $id]);
    }

    public static function nameTaken(string $name, int $exceptId = 0): bool
    {
        return self::fetchOne('SELECT id FROM zoom_accounts WHERE name = :name AND id <> :id', ['name' => $name, 'id' => $exceptId]) !== null;
    }

    public static function save(int $id, string $name, ?string $hostEmail): void
    {
        $params = ['name' => $name, 'email' => $hostEmail];
        $sql = $id === 0 ? 'INSERT INTO zoom_accounts (name, host_email) VALUES (:name, :email)' : 'UPDATE zoom_accounts SET name = :name, host_email = :email WHERE id = :id';
        self::db()->prepare($sql)->execute($id === 0 ? $params : $params + ['id' => $id]);
    }

    public static function toggle(int $id): void
    {
        self::db()->prepare('UPDATE zoom_accounts SET is_active = 1 - is_active WHERE id = :id')->execute(['id' => $id]);
    }

    /** Serialize bookings: must be the first statement of the transaction. */
    public static function lockAll(): void
    {
        self::fetchAll('SELECT id FROM zoom_accounts ORDER BY id FOR UPDATE');
    }

    /**
     * Active accounts with no pending or approved booking in the slot. The least used that day comes first,
     * so meetings are spread out and one that runs late seldom meets the next.
     * @return array<int, array{id: int, name: string}>
     */
    public static function free(string $date, string $start, string $end, int $ignoreBooking = 0): array
    {
        return self::fetchAll(
            "SELECT a.id, a.name FROM zoom_accounts a
              WHERE a.is_active = 1 AND NOT EXISTS (
                    SELECT 1 FROM zoom_bookings b
                     WHERE b.account_id = a.id AND b.booking_date = :d AND b.status IN ('pending','approved')
                       AND b.start_time < :end AND b.end_time > :start AND b.id <> :ignore)
              ORDER BY (SELECT COUNT(*) FROM zoom_bookings c WHERE c.account_id = a.id AND c.booking_date = :d2 AND c.status IN ('pending','approved')), a.id",
            ['d' => $date, 'end' => $end, 'start' => $start, 'ignore' => $ignoreBooking, 'd2' => $date],
        );
    }
}
