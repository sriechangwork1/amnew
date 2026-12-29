<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use Throwable;

/**
 * Budget years (พ.ศ.). Rows set by the office win; a year without a row is derived from
 * config('app.budget_year_start_month').
 */
final class BudgetYear extends Model
{
    /** @return array{year: int, start: string, end: string, current: bool} */
    public static function forDate(string $date): array
    {
        $row = self::fetchOne('SELECT * FROM budget_years WHERE start_date <= :a AND end_date >= :b LIMIT 1', ['a' => $date, 'b' => $date]);
        if ($row !== null) {
            return self::hydrate($row);
        }
        return self::computed(self::yearByMonth($date, (int) config('app.budget_year_start_month')));
    }

    /** The year marked current by the office, else the one covering today. @return array{year: int, start: string, end: string, current: bool} */
    public static function current(): array
    {
        $row = self::fetchOne('SELECT * FROM budget_years WHERE is_current = 1 LIMIT 1');
        return $row !== null ? self::hydrate($row) : self::forDate(date('Y-m-d'));
    }

    /** @return array{year: int, start: string, end: string, current: bool} */
    public static function get(int $year): array
    {
        $row = self::fetchOne('SELECT * FROM budget_years WHERE fiscal_year = :y', ['y' => $year]);
        return $row !== null ? self::hydrate($row) : self::computed($year);
    }

    /** @return array<int, array{year: int, start: string, end: string, current: bool}> */
    public static function all(): array
    {
        return array_map(self::hydrate(...), self::fetchAll('SELECT * FROM budget_years ORDER BY fiscal_year DESC'));
    }

    /** Years offered in filters: every saved year plus the current one and its neighbours. @return int[] */
    public static function options(): array
    {
        $current = self::current()['year'];
        $years = array_merge(array_column(self::all(), 'year'), [$current + 1, $current, $current - 1]);
        $years = array_values(array_unique($years));
        rsort($years);
        return $years;
    }

    /** Year (other than $year) whose range overlaps the given one. */
    public static function overlapping(int $year, string $start, string $end): ?int
    {
        $row = self::fetchOne(
            'SELECT fiscal_year FROM budget_years WHERE fiscal_year <> :y AND start_date <= :e AND end_date >= :s LIMIT 1',
            ['y' => $year, 'e' => $end, 's' => $start],
        );
        return $row === null ? null : (int) $row['fiscal_year'];
    }

    public static function save(int $year, string $start, string $end, bool $current): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            if ($current) {
                $pdo->exec('UPDATE budget_years SET is_current = 0');
            }
            $pdo->prepare('INSERT INTO budget_years (fiscal_year, start_date, end_date, is_current) VALUES (:y, :s, :e, :c)
                           ON DUPLICATE KEY UPDATE start_date = :s2, end_date = :e2, is_current = :c2')
                ->execute(['y' => $year, 's' => $start, 'e' => $end, 'c' => (int) $current,
                           's2' => $start, 'e2' => $end, 'c2' => (int) $current]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function delete(int $year): void
    {
        self::db()->prepare('DELETE FROM budget_years WHERE fiscal_year = :y')->execute(['y' => $year]);
    }

    /** พ.ศ. budget year of a date when the year starts on the 1st of $startMonth. */
    public static function yearByMonth(string $date, int $startMonth): int
    {
        [$y, $m] = array_map('intval', explode('-', $date));
        return $y + 543 + ($startMonth > 1 && $m >= $startMonth ? 1 : 0);
    }

    /** @return array{year: int, start: string, end: string, current: bool} */
    private static function computed(int $year): array
    {
        $month = (int) config('app.budget_year_start_month');
        $start = sprintf('%04d-%02d-01', $year - 543 - ($month > 1 ? 1 : 0), $month);
        return ['year' => $year, 'start' => $start, 'end' => date('Y-m-d', (int) strtotime($start . ' +1 year -1 day')), 'current' => false];
    }

    /** @return array{year: int, start: string, end: string, current: bool} */
    private static function hydrate(array $r): array
    {
        return ['year' => (int) $r['fiscal_year'], 'start' => (string) $r['start_date'], 'end' => (string) $r['end_date'], 'current' => (bool) $r['is_current']];
    }
}
