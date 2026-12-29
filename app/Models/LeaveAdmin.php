<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use InvalidArgumentException;
use Throwable;

/** Leave roles, approver assignments, school directors and vacation entitlements. */
final class LeaveAdmin extends Model
{
    public static function isChecker(int $userId): bool
    {
        return self::fetchOne('SELECT 1 AS ok FROM leave_staff WHERE user_id = :u', ['u' => $userId]) !== null;
    }

    public static function isDelegate(int $userId): bool
    {
        return self::fetchOne(
            'SELECT 1 AS ok FROM leave_delegates d JOIN users u ON u.id = d.user_id WHERE d.user_id = :u AND u.is_active = 1',
            ['u' => $userId],
        ) !== null;
    }

    /** Leave clerks and system officers: the only people who see registers and statistics. */
    public static function isManager(?User $user): bool
    {
        return $user !== null && ($user->role === 'officer' || self::isChecker($user->id));
    }

    /** Is this user someone's reviewer / approver? (decides which menus to show) @return array{reviewer: bool, approver: bool} */
    public static function actingRoles(int $userId): array
    {
        $row = self::fetchOne(
            "SELECT EXISTS (SELECT 1 FROM leave_assignments WHERE reviewer_id = :a)
                 OR EXISTS (SELECT 1 FROM leave_requests WHERE reviewer_id = :b AND status = 'checked') AS reviewer,
                    EXISTS (SELECT 1 FROM leave_assignments WHERE approver_id = :c)
                 OR EXISTS (SELECT 1 FROM leave_school_approvers WHERE approver_id = :d)
                 OR EXISTS (SELECT 1 FROM leave_delegates WHERE user_id = :e)
                 OR EXISTS (SELECT 1 FROM leave_requests WHERE approver_id = :f AND status = 'reviewed') AS approver",
            array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f'], $userId),
        );
        return ['reviewer' => (bool) ($row['reviewer'] ?? 0), 'approver' => (bool) ($row['approver'] ?? 0)];
    }

    /** @return int[] */
    public static function checkerIds(): array
    {
        return array_map('intval', array_column(self::fetchAll('SELECT user_id FROM leave_staff'), 'user_id'));
    }

    /** @return array<string, mixed>|null */
    public static function assignmentFor(int $userId): ?array
    {
        return self::fetchOne(
            'SELECT a.reviewer_id, a.approver_id, rv.full_name AS reviewer_name, ap.full_name AS approver_name
               FROM leave_assignments a
               LEFT JOIN users rv ON rv.id = a.reviewer_id
               LEFT JOIN users ap ON ap.id = a.approver_id
              WHERE a.user_id = :u',
            ['u' => $userId],
        );
    }

    /** Row exists = this user is a school director. @return array<string, mixed>|null */
    public static function schoolApproverFor(int $userId): ?array
    {
        return self::fetchOne(
            'SELECT s.school_name, s.approver_id, ap.full_name AS approver_name
               FROM leave_school_approvers s JOIN users ap ON ap.id = s.approver_id WHERE s.user_id = :u',
            ['u' => $userId],
        );
    }

    /** @return array<int, array{id: int, full_name: string, department: string}> */
    public static function delegates(): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'full_name' => (string) $r['full_name'], 'department' => (string) $r['department'],
        ], self::fetchAll('SELECT u.id, u.full_name, u.department FROM leave_delegates d
                             JOIN users u ON u.id = d.user_id WHERE u.is_active = 1 ORDER BY u.full_name'));
    }

    /** Members of a role table. @return int[] */
    public static function members(string $table): array
    {
        self::assertRoleTable($table);
        return array_map('intval', array_column(self::fetchAll("SELECT user_id FROM {$table}"), 'user_id'));
    }

    /** @param int[] $userIds */
    public static function replaceMembers(string $table, array $userIds): void
    {
        self::assertRoleTable($table);
        self::transaction(static function (\PDO $pdo) use ($table, $userIds): void {
            $pdo->exec("DELETE FROM {$table}");
            $stmt = $pdo->prepare("INSERT INTO {$table} (user_id) VALUES (:u)");
            foreach (array_unique($userIds) as $id) {
                $stmt->execute(['u' => $id]);
            }
        });
    }

    /** Active users who are not school directors, with their reviewer and approver. @return array<int, array<string, mixed>> */
    public static function assignments(): array
    {
        return self::fetchAll(
            'SELECT u.id, u.full_name, u.department, a.reviewer_id, a.approver_id
               FROM users u LEFT JOIN leave_assignments a ON a.user_id = u.id
              WHERE u.is_active = 1 AND NOT EXISTS (SELECT 1 FROM leave_school_approvers s WHERE s.user_id = u.id)
              ORDER BY u.full_name',
        );
    }

    /** @param array<int, array{reviewer: ?int, approver: ?int}> $assign  keyed by user id */
    public static function saveAssignments(array $assign): void
    {
        self::transaction(static function (\PDO $pdo) use ($assign): void {
            $delete = $pdo->prepare('DELETE FROM leave_assignments WHERE user_id = :u');
            $insert = $pdo->prepare('INSERT INTO leave_assignments (user_id, reviewer_id, approver_id) VALUES (:u, :r, :a)');
            foreach ($assign as $userId => $pair) {
                $delete->execute(['u' => $userId]);
                if ($pair['reviewer'] !== null || $pair['approver'] !== null) {
                    $insert->execute(['u' => $userId, 'r' => $pair['reviewer'], 'a' => $pair['approver']]);
                }
            }
        });
    }

    /** @return array<int, array<string, mixed>> */
    public static function schoolApprovers(): array
    {
        return self::fetchAll(
            'SELECT s.user_id, s.school_name, s.approver_id, u.full_name, ap.full_name AS approver_name
               FROM leave_school_approvers s JOIN users u ON u.id = s.user_id JOIN users ap ON ap.id = s.approver_id
              ORDER BY s.school_name',
        );
    }

    public static function saveSchoolApprover(int $userId, string $school, int $approverId): void
    {
        self::db()->prepare('INSERT INTO leave_school_approvers (user_id, school_name, approver_id) VALUES (:u, :s, :a)
                             ON DUPLICATE KEY UPDATE school_name = :s2, approver_id = :a2')
            ->execute(['u' => $userId, 's' => $school, 'a' => $approverId, 's2' => $school, 'a2' => $approverId]);
    }

    public static function deleteSchoolApprover(int $userId): void
    {
        self::db()->prepare('DELETE FROM leave_school_approvers WHERE user_id = :u')->execute(['u' => $userId]);
    }

    /** @return array{carried: float, annual: float} */
    public static function entitlement(int $userId, int $year): array
    {
        $row = self::fetchOne('SELECT vacation_carried, vacation_annual FROM leave_balances WHERE user_id = :u AND fiscal_year = :y', ['u' => $userId, 'y' => $year]);
        return [
            'carried' => (float) ($row['vacation_carried'] ?? config('leave.vacation_carried')),
            'annual'  => (float) ($row['vacation_annual'] ?? config('leave.vacation_annual')),
        ];
    }

    /** Entitlement of every active user for a budget year. @return array<int, array<string, mixed>> */
    public static function balances(int $year): array
    {
        $used = LeaveRequest::vacationUsedAll(BudgetYear::get($year)['start'], BudgetYear::get($year)['end']);
        $rows = self::fetchAll(
            'SELECT u.id, u.full_name, u.department, b.vacation_carried, b.vacation_annual
               FROM users u LEFT JOIN leave_balances b ON b.user_id = u.id AND b.fiscal_year = :y
              WHERE u.is_active = 1 ORDER BY u.full_name',
            ['y' => $year],
        );
        return array_map(static function (array $r) use ($used): array {
            $carried = (float) ($r['vacation_carried'] ?? config('leave.vacation_carried'));
            $annual = (float) ($r['vacation_annual'] ?? config('leave.vacation_annual'));
            $taken = $used[(int) $r['id']] ?? 0.0;
            return [
                'id' => (int) $r['id'], 'full_name' => (string) $r['full_name'], 'department' => (string) $r['department'],
                'is_default' => $r['vacation_carried'] === null,
                'carried' => $carried, 'annual' => $annual, 'total' => $carried + $annual,
                'used' => $taken, 'remaining' => $carried + $annual - $taken,
            ];
        }, $rows);
    }

    /** @param array<int, array{carried: float, annual: float}> $rows  keyed by user id */
    public static function saveBalances(int $year, array $rows): void
    {
        self::transaction(static function (\PDO $pdo) use ($year, $rows): void {
            $stmt = $pdo->prepare('INSERT INTO leave_balances (user_id, fiscal_year, vacation_carried, vacation_annual) VALUES (:u, :y, :c, :a)
                                   ON DUPLICATE KEY UPDATE vacation_carried = :c2, vacation_annual = :a2');
            foreach ($rows as $userId => $r) {
                $stmt->execute(['u' => $userId, 'y' => $year, 'c' => $r['carried'], 'a' => $r['annual'], 'c2' => $r['carried'], 'a2' => $r['annual']]);
            }
        });
    }

    private static function assertRoleTable(string $table): void
    {
        if (!in_array($table, ['leave_staff', 'leave_delegates'], true)) {
            throw new InvalidArgumentException('Invalid role table');
        }
    }

    private static function transaction(callable $work): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $work($pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
