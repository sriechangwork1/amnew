<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use InvalidArgumentException;

final class TravelRequest extends Model
{
    private const SELECT = <<<'SQL'
        SELECT r.id, r.user_id, r.subject, r.destination, r.vehicle, r.skip_reviewer,
               r.reviewer_id, r.approver_id, r.status, r.clerk_id, r.clerk_comment, r.reviewer_comment,
               r.order_text, r.remark, r.attachment_path, r.attachment_name, r.report_text, r.reported_at,
               r.decided_at, r.created_at,
               u.full_name AS requester_name, u.department AS requester_dept, u.position AS requester_position, u.email AS requester_email,
               rv.full_name AS reviewer_name, ap.full_name AS approver_name, ap.position AS approver_position, ck.full_name AS clerk_name,
               (SELECT GROUP_CONCAT(d.travel_date ORDER BY d.travel_date)
                  FROM travel_request_dates d WHERE d.request_id = r.id) AS dates_csv
        FROM travel_requests r
        JOIN users u ON u.id = r.user_id
        LEFT JOIN users rv ON rv.id = r.reviewer_id
        LEFT JOIN users ap ON ap.id = r.approver_id
        LEFT JOIN users ck ON ck.id = r.clerk_id
SQL;

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return self::fetchOne(self::SELECT . ' WHERE r.id = :id', ['id' => $id]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function list(?int $userId, string $status = ''): array
    {
        $where = [];
        $params = [];
        if ($userId !== null) {
            $where[] = 'r.user_id = :u';
            $params['u'] = $userId;
        }
        if ($status !== '') {
            $where[] = 'r.status = :s';
            $params['s'] = $status;
        }
        return self::fetchAll(
            self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY r.id DESC LIMIT 500',
            $params,
        );
    }

    /** Approved requests that cover the given day. @return array<int, array<string, mixed>> */
    public static function onDate(string $date): array
    {
        return self::fetchAll(
            self::SELECT . " WHERE r.status = 'approved'
                AND r.id IN (SELECT request_id FROM travel_request_dates WHERE travel_date = :d)
              ORDER BY r.id",
            ['d' => $date],
        );
    }

    public static function countOnDate(string $date): int
    {
        return (int) (self::fetchOne(
            "SELECT COUNT(*) AS c FROM travel_request_dates d JOIN travel_requests r ON r.id = d.request_id
              WHERE r.status = 'approved' AND d.travel_date = :d",
            ['d' => $date],
        )['c'] ?? 0);
    }

    /** @return string[] */
    public static function dates(int $id): array
    {
        $rows = self::fetchAll('SELECT travel_date FROM travel_request_dates WHERE request_id = :id ORDER BY travel_date', ['id' => $id]);
        return array_map(static fn (array $r): string => (string) $r['travel_date'], $rows);
    }

    /** @param array<string, mixed> $data  Exact column keys only. */
    public static function insert(array $data): int
    {
        $columns = array_keys($data);
        self::db()->prepare('INSERT INTO travel_requests (' . implode(', ', $columns) . ')
                             VALUES (:' . implode(', :', $columns) . ')')->execute($data);
        return (int) self::db()->lastInsertId();
    }

    public static function addDate(int $id, string $date): void
    {
        self::db()->prepare('INSERT INTO travel_request_dates (request_id, travel_date) VALUES (:r, :d)')
            ->execute(['r' => $id, 'd' => $date]);
    }

    /**
     * Move a request from one status to the next. Only the whitelisted comment columns can be written.
     * Returns false when someone else already moved it.
     * @param array<string, mixed> $fields
     */
    public static function update(int $id, string $from, string $status, array $fields, bool $final): bool
    {
        $allowed = ['clerk_id', 'clerk_comment', 'reviewer_comment', 'order_text', 'remark'];
        $sets = ['status = :status', 'decided_at = ' . ($final ? 'NOW()' : 'decided_at')];
        $params = ['status' => $status, 'id' => $id, 'from_status' => $from];
        foreach ($fields as $column => $value) {
            if (!in_array($column, $allowed, true)) {
                throw new InvalidArgumentException('Invalid column');
            }
            $sets[] = "{$column} = :{$column}";
            $params[$column] = $value;
        }
        $stmt = self::db()->prepare('UPDATE travel_requests SET ' . implode(', ', $sets) . ' WHERE id = :id AND status = :from_status');
        $stmt->execute($params);
        return $stmt->rowCount() === 1;
    }

    public static function setReport(int $id, string $text): void
    {
        self::db()->prepare('UPDATE travel_requests SET report_text = :t, reported_at = NOW() WHERE id = :id')
            ->execute(['t' => $text, 'id' => $id]);
    }

    public static function log(int $id, ?int $userId, string $action, ?string $note = null): void
    {
        self::db()->prepare('INSERT INTO travel_request_logs (request_id, user_id, action, note) VALUES (:r, :u, :a, :n)')
            ->execute(['r' => $id, 'u' => $userId, 'a' => $action, 'n' => $note]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function logs(int $id): array
    {
        return self::fetchAll(
            'SELECT l.action, l.note, l.created_at, u.full_name
               FROM travel_request_logs l LEFT JOIN users u ON u.id = l.user_id
              WHERE l.request_id = :id ORDER BY l.id',
            ['id' => $id],
        );
    }
}
