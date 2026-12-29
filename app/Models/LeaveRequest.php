<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Leave requests (kind = leave) and cancellations of approved leave (kind = cancel, ref_leave_id).
 * Taken days always mean: leave days minus the approved cancellations of that leave.
 */
final class LeaveRequest extends Model
{
    public const TYPES = ['sick' => 'ลาป่วย', 'personal' => 'ลากิจ', 'maternity' => 'ลาคลอด', 'vacation' => 'ลาพักผ่อน'];
    public const STATUSES = ['submitted', 'checked', 'reviewed', 'approved', 'rejected', 'cancelled'];
    public const PER_PAGE = 25;

    private const PENDING = "'submitted','checked','reviewed'";

    private const FROM = <<<'SQL'
        FROM leave_requests r
        JOIN users u ON u.id = r.user_id
        LEFT JOIN users rv ON rv.id = r.reviewer_id
        LEFT JOIN users ap ON ap.id = r.approver_id
        LEFT JOIN users ck ON ck.id = r.checker_id
        LEFT JOIN users ho ON ho.id = r.handover_id
SQL;

    private const SELECT = <<<'SQL'
        SELECT r.*, u.full_name AS requester_name, u.department AS requester_dept,
               u.position AS requester_position, u.email AS requester_email,
               rv.full_name AS reviewer_name, ap.full_name AS approver_name, ap.position AS approver_position,
               ck.full_name AS checker_name, ho.full_name AS handover_name,
               (SELECT COALESCE(SUM(c.days), 0) FROM leave_requests c
                 WHERE c.ref_leave_id = r.id AND c.kind = 'cancel' AND c.status = 'approved') AS cancelled_days
SQL;

    /** One row per leave with its net days; the base of every total. */
    private const NET = <<<'SQL'
        SELECT l.id, l.user_id, l.leave_type, l.status, l.start_date,
               l.days - COALESCE((SELECT SUM(c.days) FROM leave_requests c
                 WHERE c.ref_leave_id = l.id AND c.kind = 'cancel' AND c.status = 'approved'), 0) AS net_days
          FROM leave_requests l
         WHERE l.kind = 'leave'
SQL;

    private const WRITABLE = [
        'kind', 'user_id', 'leave_type', 'ref_leave_id', 'start_date', 'end_date', 'days', 'written_at',
        'last_leave_start', 'last_leave_end', 'address', 'phone', 'reason', 'skip_reviewer', 'reviewer_id',
        'approver_id', 'handover_id', 'handover_confirmed', 'checker_id', 'checker_comment',
        'reviewer_comment', 'order_text', 'remark',
    ];

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'submitted' => 'รอตรวจสอบ',
            'checked'   => 'รอผู้บังคับบัญชาขั้นต้น',
            'reviewed'  => 'รออนุมัติ',
            'approved'  => 'อนุมัติแล้ว',
            'rejected'  => 'ไม่อนุมัติ',
            'cancelled' => 'ยกเลิกแล้ว',
            default     => $status,
        };
    }

    /** "ลาป่วย" or "ยกเลิกวันลา (ลาป่วย)" */
    public static function title(array $req): string
    {
        $type = self::TYPES[$req['leave_type']] ?? (string) $req['leave_type'];
        return $req['kind'] === 'cancel' ? "ยกเลิกวันลา ({$type})" : $type;
    }

    /** Working days (Mon–Fri, minus holidays) in a range, both ends included. @param string[] $holidays */
    public static function weekdays(string $start, string $end, array $holidays = []): int
    {
        $skip = array_flip($holidays);
        $count = 0;
        for ($d = new DateTimeImmutable($start), $last = new DateTimeImmutable($end); $d <= $last; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') < 6 && !isset($skip[$d->format('Y-m-d')])) {
                $count++;
            }
        }
        return $count;
    }

    public static function calendarDays(string $start, string $end): int
    {
        return (int) (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->format('%r%a') + 1;
    }

    /**
     * Does the range touch a leave this user still holds? Days released by an approved
     * cancellation are free again.
     */
    public static function hasOverlap(int $userId, string $start, string $end, ?int $ignoreId = null): bool
    {
        $rows = self::fetchAll(
            'SELECT id, start_date, end_date FROM leave_requests
              WHERE user_id = :u AND kind = \'leave\' AND status IN (' . self::PENDING . ",'approved')
                AND start_date <= :e AND end_date >= :s AND id <> :ignore",
            ['u' => $userId, 'e' => $end, 's' => $start, 'ignore' => $ignoreId ?? 0],
        );
        foreach ($rows as $row) {
            $released = self::fetchAll(
                "SELECT start_date, end_date FROM leave_requests WHERE ref_leave_id = :id AND kind = 'cancel' AND status = 'approved'",
                ['id' => $row['id']],
            );
            $from = max($start, (string) $row['start_date']);
            $to = min($end, (string) $row['end_date']);
            if (self::hasUncovered($from, $to, $released)) {
                return true;
            }
        }
        return false;
    }

    /** True when some day of the range is outside every given range. @param array<int, array<string, mixed>> $ranges */
    public static function hasUncovered(string $from, string $to, array $ranges): bool
    {
        for ($d = new DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
            $day = $d->format('Y-m-d');
            $covered = false;
            foreach ($ranges as $r) {
                $covered = $covered || ($r['start_date'] <= $day && $day <= $r['end_date']);
            }
            if (!$covered) {
                return true;
            }
        }
        return false;
    }

    /** Cancellations of a leave that are pending or approved. @return array<int, array<string, mixed>> */
    public static function activeCancellations(int $leaveId): array
    {
        return self::fetchAll(
            "SELECT id, start_date, end_date, days, status FROM leave_requests
              WHERE ref_leave_id = :id AND kind = 'cancel' AND status IN (" . self::PENDING . ",'approved') ORDER BY start_date",
            ['id' => $leaveId],
        );
    }

    /** Vacation days taken or waiting for a decision in a date range. */
    public static function vacationUsed(int $userId, string $from, string $to, ?int $ignoreId = null): float
    {
        $row = self::fetchOne(
            'SELECT COALESCE(SUM(n.net_days), 0) AS d FROM (' . self::NET . ") n
              WHERE n.user_id = :u AND n.leave_type = 'vacation' AND n.status IN (" . self::PENDING . ",'approved')
                AND n.start_date BETWEEN :f AND :t AND n.id <> :ignore",
            ['u' => $userId, 'f' => $from, 't' => $to, 'ignore' => $ignoreId ?? 0],
        );
        return (float) ($row['d'] ?? 0);
    }

    /** Vacation days taken or waiting, for every user. @return array<int, float>  user id => days */
    public static function vacationUsedAll(string $from, string $to): array
    {
        $rows = self::fetchAll(
            'SELECT n.user_id, SUM(n.net_days) AS d FROM (' . self::NET . ") n
              WHERE n.leave_type = 'vacation' AND n.status IN (" . self::PENDING . ",'approved')
                AND n.start_date BETWEEN :f AND :t GROUP BY n.user_id",
            ['f' => $from, 't' => $to],
        );
        return array_map('floatval', array_column($rows, 'd', 'user_id'));
    }

    /** Approved net days per type for one user, optionally only leave filed before $beforeId. @return array<string, float> */
    public static function takenByType(int $userId, string $from, string $to, ?int $beforeId = null): array
    {
        $rows = self::fetchAll(
            'SELECT n.leave_type, SUM(n.net_days) AS d FROM (' . self::NET . ") n
              WHERE n.user_id = :u AND n.status = 'approved' AND n.start_date BETWEEN :f AND :t AND n.id < :before
              GROUP BY n.leave_type",
            ['u' => $userId, 'f' => $from, 't' => $to, 'before' => $beforeId ?? PHP_INT_MAX],
        );
        return array_map('floatval', array_column($rows, 'd', 'leave_type')) + array_fill_keys(array_keys(self::TYPES), 0.0);
    }

    /**
     * Approved leave per person and type in a date range (every active user, zeros included).
     * @return array<int, array<string, mixed>>
     */
    public static function stats(string $from, string $to, bool $schoolsOnly = false): array
    {
        $columns = [];
        foreach (array_keys(self::TYPES) as $type) { // fixed keys, never input
            $columns[] = "COALESCE(SUM(CASE WHEN n.leave_type = '{$type}' THEN n.net_days END), 0) AS {$type}_days";
            $columns[] = "COUNT(CASE WHEN n.leave_type = '{$type}' AND n.net_days > 0 THEN 1 END) AS {$type}_times";
        }
        return self::fetchAll(
            'SELECT u.id, u.full_name, u.department, u.position, MAX(s.school_name) AS school_name, ' . implode(', ', $columns) . '
               FROM users u ' . ($schoolsOnly ? '' : 'LEFT ') . 'JOIN leave_school_approvers s ON s.user_id = u.id
               LEFT JOIN (' . self::NET . ") n ON n.user_id = u.id AND n.status = 'approved' AND n.start_date BETWEEN :f AND :t
              WHERE u.is_active = 1
              GROUP BY u.id, u.full_name, u.department, u.position ORDER BY u.full_name",
            ['f' => $from, 't' => $to],
        );
    }

    /** Most recent approved sick leave (pre-fills "ลาครั้งสุดท้าย"). @return array<string, mixed>|null */
    public static function lastSick(int $userId): ?array
    {
        return self::fetchOne(
            "SELECT start_date, end_date FROM leave_requests
              WHERE user_id = :u AND kind = 'leave' AND leave_type = 'sick' AND status = 'approved'
              ORDER BY end_date DESC LIMIT 1",
            ['u' => $userId],
        );
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id, bool $lock = false): ?array
    {
        if ($lock) {
            self::db()->prepare('SELECT id FROM leave_requests WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }
        return self::fetchOne(self::SELECT . ' ' . self::FROM . ' WHERE r.id = :id', ['id' => $id]);
    }

    /** One user's own requests. @return array<int, array<string, mixed>> */
    public static function ownedBy(int $userId, string $status = ''): array
    {
        return self::fetchAll(
            self::SELECT . ' ' . self::FROM . ' WHERE r.user_id = :u' . ($status !== '' ? ' AND r.status = :s' : '') . ' ORDER BY r.id DESC LIMIT 500',
            $status !== '' ? ['u' => $userId, 's' => $status] : ['u' => $userId],
        );
    }

    /** Requests waiting for this user at one stage. @return array<int, array<string, mixed>> */
    public static function queue(string $status, int $userId): array
    {
        $actor = match ($status) {
            'submitted' => '',
            'checked'   => ' AND r.reviewer_id = :actor',
            'reviewed'  => ' AND r.approver_id = :actor',
            default     => throw new InvalidArgumentException('Invalid stage'),
        };
        return self::fetchAll(
            self::SELECT . ' ' . self::FROM . " WHERE r.status = :s AND r.user_id <> :me{$actor} ORDER BY r.id",
            ['s' => $status, 'me' => $userId] + ($actor !== '' ? ['actor' => $userId] : []),
        );
    }

    /** Requests naming this user as the person taking over the work. @return array<int, array<string, mixed>> */
    public static function handoversTo(int $userId): array
    {
        return self::fetchAll(
            self::SELECT . ' ' . self::FROM . " WHERE r.handover_id = :u AND r.status NOT IN ('cancelled','rejected') ORDER BY r.id DESC LIMIT 200",
            ['u' => $userId],
        );
    }

    /** Approved leave of a user, newest first (cancellation picker). @return array<int, array<string, mixed>> */
    public static function approvedLeaves(int $userId): array
    {
        return self::fetchAll(
            self::SELECT . ' ' . self::FROM . " WHERE r.user_id = :u AND r.kind = 'leave' AND r.status = 'approved'
              ORDER BY r.start_date DESC LIMIT 100",
            ['u' => $userId],
        );
    }

    /** People on approved leave on a day, leaving out days released by a cancellation. @return array<int, array<string, mixed>> */
    public static function onDate(string $date): array
    {
        return self::fetchAll(self::SELECT . ' ' . self::FROM . self::ON_DATE . ' ORDER BY u.full_name', ['d1' => $date, 'd2' => $date, 'd3' => $date, 'd4' => $date]);
    }

    public static function countOnDate(string $date): int
    {
        return (int) (self::fetchOne('SELECT COUNT(*) AS c ' . self::FROM . self::ON_DATE, ['d1' => $date, 'd2' => $date, 'd3' => $date, 'd4' => $date])['c'] ?? 0);
    }

    private const ON_DATE = <<<'SQL'
         WHERE r.kind = 'leave' AND r.status = 'approved' AND r.start_date <= :d1 AND r.end_date >= :d2
           AND NOT EXISTS (SELECT 1 FROM leave_requests x WHERE x.ref_leave_id = r.id AND x.kind = 'cancel'
                              AND x.status = 'approved' AND x.start_date <= :d3 AND x.end_date >= :d4)
SQL;

    /**
     * Register of all requests. page = null returns every match (export).
     * @param array{q?: string, type?: string, status?: string, kind?: string, from?: ?string, to?: ?string} $filters
     * @return array{rows: array<int, array<string, mixed>>, total: int, days: float}
     */
    public static function register(array $filters, ?int $page): array
    {
        $where = ['1 = 1'];
        $params = [];
        foreach (['type' => 'r.leave_type', 'status' => 'r.status', 'kind' => 'r.kind'] as $key => $column) {
            if (($filters[$key] ?? '') !== '') {
                $where[] = "{$column} = :{$key}";
                $params[$key] = $filters[$key];
            }
        }
        if (!empty($filters['from'])) {
            $where[] = 'r.end_date >= :from';
            $params['from'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where[] = 'r.start_date <= :to';
            $params['to'] = $filters['to'];
        }
        $q = (string) ($filters['q'] ?? '');
        if ($q !== '') {
            if (preg_match('/^LV-?0*(\d+)$/i', $q, $m) === 1) {
                $where[] = 'r.id = :no';
                $params['no'] = (int) $m[1];
            } else {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $where[] = '(u.full_name LIKE :q1 OR u.department LIKE :q2)';
                $params += ['q1' => $like, 'q2' => $like];
            }
        }
        $sqlWhere = ' WHERE ' . implode(' AND ', $where);
        $sum = self::fetchOne('SELECT COUNT(*) AS c, COALESCE(SUM(r.days), 0) AS d ' . self::FROM . $sqlWhere, $params);
        $limit = $page === null ? '' : ' LIMIT ' . self::PER_PAGE . ' OFFSET ' . (max(1, $page) - 1) * self::PER_PAGE;
        return [
            'rows'  => self::fetchAll(self::SELECT . ' ' . self::FROM . $sqlWhere . ' ORDER BY r.id DESC' . $limit, $params),
            'total' => (int) ($sum['c'] ?? 0),
            'days'  => (float) ($sum['d'] ?? 0),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function insert(array $data): int
    {
        self::assertColumns($data);
        $columns = array_keys($data);
        self::db()->prepare('INSERT INTO leave_requests (' . implode(', ', $columns) . ')
                             VALUES (:' . implode(', :', $columns) . ')')->execute($data);
        return (int) self::db()->lastInsertId();
    }

    /** Edit a request the owner has not had checked yet. @param array<string, mixed> $data */
    public static function edit(int $id, array $data): void
    {
        self::assertColumns($data);
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($data)));
        self::db()->prepare("UPDATE leave_requests SET {$sets} WHERE id = :id AND status = 'submitted'")->execute($data + ['id' => $id]);
    }

    /**
     * Move from one status to another. Returns false when the request is no longer at $from.
     * @param array<string, mixed> $fields
     */
    public static function advance(int $id, string $from, string $to, array $fields, bool $final): bool
    {
        self::assertColumns($fields);
        $sets = ['status = :to_status', 'decided_at = ' . ($final ? 'NOW()' : 'decided_at')];
        foreach (array_keys($fields) as $column) {
            $sets[] = "{$column} = :{$column}";
        }
        $stmt = self::db()->prepare('UPDATE leave_requests SET ' . implode(', ', $sets) . ' WHERE id = :id AND status = :from_status');
        $stmt->execute($fields + ['to_status' => $to, 'id' => $id, 'from_status' => $from]);
        return $stmt->rowCount() === 1;
    }

    public static function confirmHandover(int $id, int $userId): bool
    {
        $stmt = self::db()->prepare("UPDATE leave_requests SET handover_confirmed = 1
                                      WHERE id = :id AND handover_id = :u AND handover_confirmed = 0 AND status = 'submitted'");
        $stmt->execute(['id' => $id, 'u' => $userId]);
        return $stmt->rowCount() === 1;
    }

    public static function countWaitingHandover(int $userId): int
    {
        return (int) (self::fetchOne(
            "SELECT COUNT(*) AS c FROM leave_requests WHERE handover_id = :u AND handover_confirmed = 0 AND status = 'submitted'",
            ['u' => $userId],
        )['c'] ?? 0);
    }

    public static function log(int $id, ?int $userId, string $action, ?string $note = null): void
    {
        self::db()->prepare('INSERT INTO leave_request_logs (request_id, user_id, action, note) VALUES (:r, :u, :a, :n)')
            ->execute(['r' => $id, 'u' => $userId, 'a' => $action, 'n' => $note]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function logs(int $id): array
    {
        return self::fetchAll(
            'SELECT l.action, l.note, l.created_at, l.user_id, u.full_name
               FROM leave_request_logs l LEFT JOIN users u ON u.id = l.user_id
              WHERE l.request_id = :id ORDER BY l.id',
            ['id' => $id],
        );
    }

    /** @param array<string, mixed> $data */
    private static function assertColumns(array $data): void
    {
        if (array_diff(array_keys($data), self::WRITABLE) !== []) {
            throw new InvalidArgumentException('Invalid column');
        }
    }
}
