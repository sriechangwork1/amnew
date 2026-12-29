<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** Document metadata. Requests refer to documents by (module, ref_id, kind). */
final class Document extends Model
{
    public const KIND_LABELS = [
        'attachment'     => 'เอกสารแนบ',
        'odometer_photo' => 'รูปเลขไมล์',
        'form_pdf'       => 'แบบฟอร์มคำขอ',
        'order_pdf'      => 'คำสั่ง',
        'report'         => 'รายงาน',
    ];

    private const COLUMNS = [
        'module', 'ref_id', 'kind', 'original_name', 'mime_type', 'size_bytes', 'sha256',
        'storage', 'local_path', 'uploaded_by',
    ];

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return self::fetchOne('SELECT * FROM documents WHERE id = :id', ['id' => $id]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function forRequest(string $module, int $refId): array
    {
        return self::fetchAll(
            'SELECT d.*, u.full_name AS uploader_name FROM documents d LEFT JOIN users u ON u.id = d.uploaded_by
              WHERE d.module = :m AND d.ref_id = :r ORDER BY d.id',
            ['m' => $module, 'r' => $refId],
        );
    }

    /** @param array<string, mixed> $data */
    public static function insert(array $data): int
    {
        $row = [];
        foreach (self::COLUMNS as $column) {
            $row[$column] = $data[$column] ?? null;
        }
        self::db()->prepare('INSERT INTO documents (' . implode(', ', self::COLUMNS) . ')
                             VALUES (:' . implode(', :', self::COLUMNS) . ')')->execute($row);
        return (int) self::db()->lastInsertId();
    }

    /** @return array<int, array<string, mixed>> */
    public static function pending(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        return self::fetchAll("SELECT * FROM documents WHERE sync_status = 'pending' ORDER BY id LIMIT {$limit}");
    }

    public static function markSynced(int $id, string $driveFileId): void
    {
        self::db()->prepare("UPDATE documents SET storage = 'drive', drive_file_id = :f, local_path = NULL,
                                    sync_status = 'synced', sync_error = NULL, synced_at = NOW() WHERE id = :id")
            ->execute(['f' => $driveFileId, 'id' => $id]);
    }

    /** Count a failed upload; returns true when this attempt used up the limit. */
    public static function markFailedAttempt(int $id, string $error, int $maxAttempts): bool
    {
        self::db()->prepare('UPDATE documents SET sync_attempts = sync_attempts + 1, sync_error = :e WHERE id = :id')
            ->execute(['e' => mb_substr($error, 0, 500), 'id' => $id]);
        $stmt = self::db()->prepare("UPDATE documents SET sync_status = 'failed'
                                      WHERE id = :id AND sync_status = 'pending' AND sync_attempts >= :m");
        $stmt->execute(['id' => $id, 'm' => $maxAttempts]);
        return $stmt->rowCount() === 1;
    }

    /** Put failed documents back in the queue. */
    public static function retryFailed(): int
    {
        $stmt = self::db()->prepare("UPDATE documents SET sync_status = 'pending', sync_attempts = 0 WHERE sync_status = 'failed'");
        $stmt->execute();
        return $stmt->rowCount();
    }

    public static function log(int $id, ?int $userId, string $action, ?string $note = null): void
    {
        self::db()->prepare('INSERT INTO document_logs (document_id, user_id, action, note) VALUES (:d, :u, :a, :n)')
            ->execute(['d' => $id, 'u' => $userId, 'a' => $action, 'n' => $note === null ? null : mb_substr($note, 0, 500)]);
    }
}
