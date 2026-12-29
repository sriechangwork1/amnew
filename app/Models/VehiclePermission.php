<?php

declare(strict_types=1);

namespace App\Models;


use App\Core\Model;

final class VehiclePermission extends Model
{
    /** Stage roles in approval order. */
    public const ROLE_LABELS = [
        'checker'  => 'เจ้าหน้าที่ตรวจสอบ',
        'reviewer' => 'ผู้ให้ความเห็นชอบ',
        'approver' => 'ผู้อนุมัติ',
    ];

    public static function has(int $userId, string $role): bool
    {
        return self::fetchOne(
            'SELECT 1 AS ok FROM vehicle_permissions WHERE user_id = :u AND role = :r',
            ['u' => $userId, 'r' => $role],
        ) !== null;
    }

    /** @return int[] */
    public static function userIds(string $role): array
    {
        return array_map('intval', array_column(self::fetchAll('SELECT user_id FROM vehicle_permissions WHERE role = :r', ['r' => $role]), 'user_id'));
    }

    /** Vehicle staff = system officer, or anyone holding a vehicle stage role. */
    public static function isStaff(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->role === 'officer') {
            return true;
        }
        return self::fetchOne('SELECT 1 AS ok FROM vehicle_permissions WHERE user_id = :u LIMIT 1', ['u' => $user->id]) !== null;
    }

    /** Active users with their vehicle roles (settings matrix). @return array<int, array{id: int, full_name: string, department: string, roles: string[]}> */
    public static function matrix(): array
    {
        $users = self::fetchAll('SELECT id, full_name, department FROM users WHERE is_active = 1 ORDER BY id');
        $roles = [];
        foreach (self::fetchAll('SELECT user_id, role FROM vehicle_permissions') as $row) {
            $roles[(int) $row['user_id']][] = (string) $row['role'];
        }
        return array_map(static fn (array $u): array => [
            'id'         => (int) $u['id'],
            'full_name'  => (string) $u['full_name'],
            'department' => (string) $u['department'],
            'roles'      => $roles[(int) $u['id']] ?? [],
        ], $users);
    }

    /** @param string[] $roles */
    public static function replaceFor(int $userId, array $roles): void
    {
        $pdo = self::db();
        $pdo->prepare('DELETE FROM vehicle_permissions WHERE user_id = :u')->execute(['u' => $userId]);
        $stmt = $pdo->prepare('INSERT INTO vehicle_permissions (user_id, role) VALUES (:u, :r)');
        foreach ($roles as $role) {
            $stmt->execute(['u' => $userId, 'r' => $role]);
        }
    }
}
