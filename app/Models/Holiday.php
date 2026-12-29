<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use Throwable;

final class Holiday extends Model
{
    /** Holiday dates in a range. @return string[] */
    public static function between(string $from, string $to): array
    {
        return array_map(
            static fn (array $r): string => (string) $r['holiday_date'],
            self::fetchAll('SELECT holiday_date FROM holidays WHERE holiday_date BETWEEN :f AND :t', ['f' => $from, 't' => $to]),
        );
    }

    /** @return array<int, array{holiday_date: string, name: string}> */
    public static function all(): array
    {
        return self::fetchAll('SELECT holiday_date, name FROM holidays ORDER BY holiday_date DESC');
    }

    /** @param array<string, string> $items  date => name */
    public static function import(array $items): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO holidays (holiday_date, name) VALUES (:d, :n) ON DUPLICATE KEY UPDATE name = :n2');
            foreach ($items as $date => $name) {
                $stmt->execute(['d' => $date, 'n' => $name, 'n2' => $name]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function delete(string $date): void
    {
        self::db()->prepare('DELETE FROM holidays WHERE holiday_date = :d')->execute(['d' => $date]);
    }

    /**
     * Parse pasted lines "2027-01-01, วันขึ้นปีใหม่" or "1/1/2570, วันขึ้นปีใหม่" (พ.ศ.).
     * @return array{items: array<string, string>, error: ?string}
     */
    public static function parse(string $text): array
    {
        $items = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $i => $line) {
            $line = trim($line, " \t\u{FEFF}");
            if ($line === '') {
                continue;
            }
            $fail = ['items' => [], 'error' => 'บรรทัดที่ ' . ($i + 1) . ' ไม่ถูกต้อง: ' . mb_substr($line, 0, 60)];
            $parts = preg_split('/[,\t]/', $line, 2) ?: [];
            $name = trim((string) ($parts[1] ?? ''), " \t\"");
            $raw = trim($parts[0], " \"");
            if (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $raw, $m) === 1) {
                [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $raw, $m) === 1) {
                [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } else {
                return $fail;
            }
            $y = $y > 2400 ? $y - 543 : $y;
            if ($name === '' || mb_strlen($name) > 150 || !checkdate($mo, $d, $y)) {
                return $fail;
            }
            $items[sprintf('%04d-%02d-%02d', $y, $mo, $d)] = $name;
        }
        return ['items' => $items, 'error' => $items === [] ? 'กรุณากรอกวันหยุดอย่างน้อย 1 วัน' : null];
    }
}
