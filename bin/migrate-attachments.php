<?php

declare(strict_types=1);

/**
 * Move travel attachments saved by the old version (travel_requests.attachment_path) into documents.
 * The original file is deleted only after the copy is stored and its sha256 matches. Safe to run again.
 */

use App\Core\Database;
use App\Models\Document;
use App\Services\DocumentService;

require __DIR__ . '/bootstrap.php';
single_instance('migrate-attachments');

$root = dirname(__DIR__) . '/storage/uploads/';
$pdo = Database::connection();
$service = new DocumentService();
$moved = $skipped = 0;

foreach ($pdo->query('SELECT id, user_id, attachment_path, attachment_name FROM travel_requests WHERE attachment_path IS NOT NULL')->fetchAll() as $row) {
    $path = (string) $row['attachment_path'];
    $file = $root . $path;
    if (preg_match('#^travel/[a-f0-9]{32}\.(pdf|jpg|png)$#', $path) !== 1 || !is_file($file)) {
        fwrite(STDERR, travel_no((int) $row['id']) . ": file not found, skipped\n");
        $skipped++;
        continue;
    }
    $hash = (string) hash_file('sha256', $file);
    $pdo->beginTransaction();
    try {
        $id = $service->attach(
            ['tmp' => $file, 'name' => (string) ($row['attachment_name'] ?: basename($path)), 'mime' => (string) (new finfo(FILEINFO_MIME_TYPE))->file($file)],
            'travel', (int) $row['id'], 'attachment', (int) $row['user_id'],
        );
        if (hash('sha256', $service->contents(Document::find($id))) !== $hash) {
            throw new RuntimeException('sha256 mismatch');
        }
        $pdo->prepare('UPDATE travel_requests SET attachment_path = NULL, attachment_name = NULL WHERE id = ?')->execute([$row['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, travel_no((int) $row['id']) . ': ' . $e->getMessage() . "\n");
        $skipped++;
        continue;
    }
    // Drive copy is verified by checksum in GoogleDriveStorage; until then the local copy is kept by documents.
    unlink($file);
    $service->syncRequest('travel', (int) $row['id']);
    $moved++;
}
echo "moved={$moved} skipped={$skipped}\n";
exit($skipped > 0 ? 1 : 0);
