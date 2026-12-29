<?php

declare(strict_types=1);

/**
 * Move documents still on this server to Google Drive.
 *   php bin/sync-documents.php                  (cron, every 10 minutes)
 *   php bin/sync-documents.php --retry-failed   (re-queue documents that used up their attempts)
 */

use App\Models\Document;
use App\Services\DocumentService;

require __DIR__ . '/bootstrap.php';
single_instance('sync-documents');

if (config('documents.storage') !== 'drive') {
    echo "DOCUMENT_STORAGE is local: nothing to sync.\n";
    exit(0);
}
if (in_array('--retry-failed', $argv, true)) {
    echo 'Re-queued ' . Document::retryFailed() . " failed document(s).\n";
}

$service = new DocumentService();
$ok = $failed = 0;
foreach (Document::pending() as $doc) {
    $service->sync($doc) ? $ok++ : $failed++;
}
echo date('c') . " synced={$ok} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
