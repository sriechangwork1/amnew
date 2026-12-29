<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

use Throwable;

/** Travel-permission roles: clerks, reviewer/approver assignments, and delegate approvers. */
final class TravelAdmin extends Model
{
    public static function isClerk(int $userId): bool
    {
        return self::fetchOne('SELECT 1 AS ok FROM travel_staff WHERE user_id = :u', ['u' => $userId]) !== null;
    }

    /** @return int[] */
    public static function clerkIds(): array
    {
        return array_map('intval', array_column(self::fetchAll('SELECT user_id FROM travel_staff'), 'user_id'));
    }

    public static function isDelegate(int $userId): bool
    {
        return self::fetchOne('SELECT 1 AS ok FROM travel_delegates WHERE user_id = :u', ['u' => $userId]) !== null;
    }

    /** Anyone who handles travel permissions (clerk, delegate, reviewer or approver) or the system officer. */
    public static function isStaff(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->role === 'officer') {
            return true;
        }
        return self::fetchOne(
            'SELECT 1 AS ok FROM travel_staff WHERE user_id = :a
             UNION SELECT 1 FROM travel_delegates WHERE user_id = :b
             UNION SELECT 1 FROM travel_assignments WHERE reviewer_id = :c OR approver_id = :d
             LIMIT 1',
            ['a' => $user->id, 'b' => $user->id, 'c' => $user->id, 'd' => $user->id],
        ) !== null;
    }

    /** @return array<string, mixed>|null */
    public static function assignmentFor(int $userId): ?array
    {
        return self::fetchOne(
            'SELECT a.reviewer_id, a.approver_id, rv.full_name AS reviewer_name, ap.full_name AS approver_name
               FROM travel_assignments a
               LEFT JOIN users rv ON rv.id = a.reviewer_id
               LEFT JOIN users ap ON ap.id = a.approver_id
              WHERE a.user_id = :u',
            ['u' => $userId],
        );
    }

    /** @return array<int, array{id: int, full_name: string, department: string}> */
    public static function delegates(): array
    {
        $rows = self::fetchAll(
            'SELECT u.id, u.full_name, u.department FROM travel_delegates d
               JOIN users u ON u.id = d.user_id WHERE u.is_active = 1 ORDER BY u.id',
        );
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'full_name' => (string) $r['full_name'], 'department' => (string) $r['department'],
        ], $rows);
    }

    /** Every active user with their travel roles (settings page). */
    /** @return array<int, array<string, mixed>> */
    public static function matrix(): array
    {
        $rows = self::fetchAll(
            'SELECT u.id, u.full_name, u.department,
                    (SELECT 1 FROM travel_staff s WHERE s.user_id = u.id) AS is_clerk,
                    (SELECT 1 FROM travel_delegates d WHERE d.user_id = u.id) AS is_delegate,
                    a.reviewer_id, a.approver_id
               FROM users u LEFT JOIN travel_assignments a ON a.user_id = u.id
              WHERE u.is_active = 1 ORDER BY u.id',
        );
        return array_map(static fn (array $r): array => [
            'id'          => (int) $r['id'],
            'full_name'   => (string) $r['full_name'],
            'department'  => (string) $r['department'],
            'clerk'       => $r['is_clerk'] !== null,
            'delegate'    => $r['is_delegate'] !== null,
            'reviewer_id' => $r['reviewer_id'] === null ? null : (int) $r['reviewer_id'],
            'approver_id' => $r['approver_id'] === null ? null : (int) $r['approver_id'],
        ], $rows);
    }

    /** @return array<int, array{id: int, full_name: string}> */
    public static function activeUsers(): array
    {
        $rows = self::fetchAll('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY id');
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'full_name' => (string) $r['full_name']], $rows);
    }

    /**
     * Replace all travel roles in one transaction.
     * @param int[] $clerks
     * @param int[] $delegates
     * @param array<int, array{reviewer: ?int, approver: ?int}> $assign  keyed by user id
     */
    public static function saveAll(array $clerks, array $delegates, array $assign): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM travel_staff');
            $stmt = $pdo->prepare('INSERT INTO travel_staff (user_id) VALUES (:u)');
            foreach ($clerks as $id) {
                $stmt->execute(['u' => $id]);
            }

            $pdo->exec('DELETE FROM travel_delegates');
            $stmt = $pdo->prepare('INSERT INTO travel_delegates (user_id) VALUES (:u)');
            foreach ($delegates as $id) {
                $stmt->execute(['u' => $id]);
            }

            $pdo->exec('DELETE FROM travel_assignments');
            $stmt = $pdo->prepare('INSERT INTO travel_assignments (user_id, reviewer_id, approver_id) VALUES (:u, :r, :a)');
            foreach ($assign as $userId => $pair) {
                if ($pair['reviewer'] === null && $pair['approver'] === null) {
                    continue;
                }
                $stmt->execute(['u' => $userId, 'r' => $pair['reviewer'], 'a' => $pair['approver']]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
