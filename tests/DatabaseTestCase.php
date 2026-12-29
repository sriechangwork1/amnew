<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\User;
use PDO;
use PHPUnit\Framework\TestCase;

/** Empties the database before each test and adds a standard set of people (fictional). */
abstract class DatabaseTestCase extends TestCase
{
    protected const PASSWORD = 'Password123!';
    private static ?string $hash = null;

    /** @var array<string, User> */
    protected array $u = [];
    protected PDO $db;

    protected function setUp(): void
    {
        $this->db = Database::connection();
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $this->db->exec("DELETE FROM `{$table}`");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');

        self::$hash ??= password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $insert = $this->db->prepare('INSERT INTO users (username, password_hash, full_name, department, position, role, email) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach (['officer', 'requester', 'reviewer', 'director', 'deputy', 'school', 'other'] as $name) {
            $insert->execute([$name, self::$hash, "ทดสอบ {$name}", 'กลุ่มทดสอบ', 'ตำแหน่งทดสอบ', $name === 'officer' ? 'officer' : 'requester', "{$name}@example.test"]);
            $this->u[$name] = User::find((int) $this->db->lastInsertId());
        }
        $id = fn (string $n): int => $this->u[$n]->id;
        foreach (['travel', 'leave'] as $module) {
            $this->db->exec("INSERT INTO {$module}_staff VALUES ({$id('officer')})");
            $this->db->exec("INSERT INTO {$module}_delegates VALUES ({$id('director')}), ({$id('deputy')})");
            $this->db->exec("INSERT INTO {$module}_assignments VALUES ({$id('requester')}, {$id('reviewer')}, {$id('director')})");
        }
        $this->db->exec("INSERT INTO leave_school_approvers VALUES ({$id('school')}, 'โรงเรียนทดสอบ', {$id('director')})");
        $this->db->exec("INSERT INTO vehicle_permissions VALUES ({$id('officer')}, 'checker'), ({$id('reviewer')}, 'reviewer'), ({$id('director')}, 'approver')");
    }

    protected function value(string $sql): mixed
    {
        return $this->db->query($sql)->fetchColumn();
    }

    /** @param array{ok: bool, error?: string} $result */
    protected function assertOk(array $result): void
    {
        self::assertTrue($result['ok'], $result['error'] ?? '');
    }

    /** @param array{ok: bool, error?: string} $result */
    protected function assertRefused(array $result, string $contains): void
    {
        self::assertFalse($result['ok'], 'expected a refusal');
        self::assertStringContainsString($contains, $result['error']);
    }

    /** A small file on disk shaped like DocumentService::check() output. @return array{tmp: string, name: string, mime: string} */
    protected function pdfFile(string $name = 'ใบรับรองแพทย์.pdf', string $body = 'test'): array
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'tst');
        file_put_contents($tmp, "%PDF-1.4\n{$body}\n%%EOF");
        return ['tmp' => $tmp, 'name' => $name, 'mime' => 'application/pdf'];
    }
}
