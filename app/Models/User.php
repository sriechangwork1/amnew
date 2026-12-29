<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class User extends Model
{
    protected static string $table = 'users';
    private const WRITABLE = [
        'username', 'full_name', 'department', 'position', 'email', 'role', 'is_active',
        'password_hash', 'must_change_password', 'thaid_hash', 'thaid_last4',
    ];

    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $fullName,
        public readonly string $department,
        public readonly string $role,
        public readonly bool $active,
        public readonly string $passwordHash,
        public readonly string $position = '',
        public readonly string $email = '',
        public readonly bool $mustChangePassword = false,
        public readonly ?string $thaidHash = null,
        public readonly ?string $thaidLast4 = null,
        public readonly ?string $lastLoginAt = null,
        public readonly ?string $lastLoginMethod = null,
    ) {
    }

    public static function find(int $id): ?self
    {
        $row = self::fetchOne('SELECT * FROM users WHERE id = :id LIMIT 1', ['id' => $id]);
        return $row === null ? null : self::fromRow($row);
    }

    public static function findByUsername(string $username): ?self
    {
        $row = self::fetchOne('SELECT * FROM users WHERE username = :username LIMIT 1', ['username' => $username]);
        return $row === null ? null : self::fromRow($row);
    }

    public static function findByThaid(string $hash): ?self
    {
        $row = self::fetchOne('SELECT * FROM users WHERE thaid_hash = :h LIMIT 1', ['h' => $hash]);
        return $row === null ? null : self::fromRow($row);
    }

    public function hasPassword(): bool
    {
        return $this->passwordHash !== '';
    }

    /** Changes with the password or the linked ThaID, which ends sessions started before the change. */
    public function credentialStamp(): string
    {
        return hash('sha256', $this->passwordHash . '|' . $this->thaidHash);
    }

    public function recordLogin(string $method): void
    {
        self::db()->prepare('UPDATE users SET last_login_at = :t, last_login_method = :m WHERE id = :id')
            ->execute(['t' => date('Y-m-d H:i:s'), 'm' => $method, 'id' => $this->id]);
    }

    /** Every account, for the officer's list. @return array<int, array<string, mixed>> */
    public static function accounts(): array
    {
        return self::fetchAll("SELECT id, username, full_name, department, position, role, is_active, last_login_at,
                                      password_hash <> '' AS has_password, thaid_hash IS NOT NULL AS has_thaid
                                 FROM users ORDER BY is_active DESC, full_name");
    }

    /** @return string[] */
    public static function departments(): array
    {
        return array_column(self::fetchAll("SELECT DISTINCT department FROM users WHERE department <> '' ORDER BY department"), 'department');
    }

    /** Serialize account changes, so two officers cannot remove each other's rights at once (call inside a transaction). */
    public static function lockOfficers(): void
    {
        self::fetchAll("SELECT id FROM users WHERE role = 'officer' ORDER BY id FOR UPDATE");
    }

    public static function isActiveOfficer(int $id): bool
    {
        return self::fetchOne("SELECT 1 AS ok FROM users WHERE id = :id AND role = 'officer' AND is_active = 1", ['id' => $id]) !== null;
    }

    /** @param array<string, mixed> $data */
    public static function create(array $data): int
    {
        $data = array_intersect_key($data, array_flip(self::WRITABLE));
        $columns = array_keys($data);
        self::db()->prepare('INSERT INTO users (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($data);
        return (int) self::db()->lastInsertId();
    }

    /** @param array<string, mixed> $data @return string[] names of the columns that changed */
    public static function updateAccount(int $id, array $data): array
    {
        $now = self::fetchOne('SELECT * FROM users WHERE id = :id FOR UPDATE', ['id' => $id]) ?? [];
        $data = array_filter(
            array_intersect_key($data, array_flip(self::WRITABLE)),
            static fn (mixed $v, string $k): bool => ($v === null ? null : (string) $v) !== ($now[$k] === null ? null : (string) $now[$k]),
            ARRAY_FILTER_USE_BOTH,
        );
        if ($data !== []) {
            $set = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($data)));
            self::db()->prepare("UPDATE users SET {$set} WHERE id = :id")->execute($data + ['id' => $id]);
        }
        return array_keys($data);
    }

    public static function log(int $userId, int $actorId, string $action, string $detail = ''): void
    {
        self::db()->prepare('INSERT INTO user_logs (user_id, actor_id, action, detail, created_at) VALUES (:u, :a, :c, :d, :t)')
            ->execute(['u' => $userId, 'a' => $actorId, 'c' => $action, 'd' => $detail, 't' => date('Y-m-d H:i:s')]);
    }

    /** @return array<int, array{created_at: string, actor_name: string, label: string}> */
    public static function logs(int $userId): array
    {
        $names = [
            'username' => 'ชื่อผู้ใช้', 'full_name' => 'ชื่อ-สกุล', 'department' => 'หน่วยงาน', 'position' => 'ตำแหน่ง', 'email' => 'อีเมล', 'role' => 'สิทธิ์',
            'is_active' => 'สถานะบัญชี', 'thaid_hash' => 'ThaID', 'password_hash' => 'การใช้รหัสผ่าน',
        ];
        $rows = self::fetchAll('SELECT l.created_at, l.action, l.detail, a.full_name AS actor_name
                                  FROM user_logs l JOIN users a ON a.id = l.actor_id WHERE l.user_id = :u ORDER BY l.id DESC LIMIT 20', ['u' => $userId]);
        return array_map(static function (array $r) use ($names): array {
            $changed = implode(', ', array_intersect_key($names, array_flip(explode(',', (string) $r['detail']))));
            $label = match ($r['action']) {
                'created' => 'เพิ่มบัญชี',
                'password_reset' => 'ออกรหัสผ่านชั่วคราว',
                default => 'แก้ไข ' . $changed,
            };
            return ['created_at' => (string) $r['created_at'], 'actor_name' => (string) $r['actor_name'], 'label' => $label];
        }, $rows);
    }

    /** How many active people have this user as reviewer or approver. */
    public static function approverFor(int $id): int
    {
        $row = self::fetchOne('SELECT COUNT(DISTINCT x.user_id) AS c FROM (
                SELECT user_id FROM travel_assignments WHERE reviewer_id = :a OR approver_id = :b
                UNION ALL SELECT user_id FROM leave_assignments WHERE reviewer_id = :c OR approver_id = :d
                UNION ALL SELECT user_id FROM leave_school_approvers WHERE approver_id = :e
            ) x JOIN users u ON u.id = x.user_id AND u.is_active = 1', ['a' => $id, 'b' => $id, 'c' => $id, 'd' => $id, 'e' => $id]);
        return (int) $row['c'];
    }

    public function updatePassword(string $plain): void
    {
        $stmt = self::db()->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $stmt->execute([
            'hash' => password_hash($plain, PASSWORD_DEFAULT),
            'id'   => $this->id,
        ]);
    }

    /** Set a password chosen by the user and lift the forced change. */
    public function changePassword(string $plain): void
    {
        self::db()->prepare('UPDATE users SET password_hash = :hash, must_change_password = 0 WHERE id = :id')
            ->execute(['hash' => password_hash($plain, PASSWORD_DEFAULT), 'id' => $this->id]);
    }

    /** Lock the user row to serialize that user's requests (call inside a transaction). */
    public static function lock(int $id): void
    {
        self::db()->prepare('SELECT id FROM users WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
    }

    /** @return array<int, array{id: int, full_name: string, department: string}> */
    public static function active(): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'full_name' => (string) $r['full_name'], 'department' => (string) $r['department'],
        ], self::fetchAll('SELECT id, full_name, department FROM users WHERE is_active = 1 ORDER BY full_name'));
    }

    /** Active system officers with an email address. @return array<int, array{email: string, full_name: string}> */
    public static function officerContacts(): array
    {
        return self::fetchAll("SELECT email, full_name FROM users WHERE role = 'officer' AND is_active = 1 AND email <> ''");
    }

    /** @param array<string, mixed> $row */
    private static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['username'],
            (string) $row['full_name'],
            (string) $row['department'],
            (string) $row['role'],
            (bool) $row['is_active'],
            (string) $row['password_hash'],
            (string) $row['position'],
            (string) ($row['email'] ?? ''),
            (bool) $row['must_change_password'],
            $row['thaid_hash'],
            $row['thaid_last4'],
            $row['last_login_at'],
            $row['last_login_method'],
        );
    }
}
