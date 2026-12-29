<?php
/** @var array $documents  rows from Document::forRequest() */
use App\Models\Document;
?>
<?php if ($documents === []): ?>
    <p class="small text-secondary mb-0">ไม่มีเอกสาร</p>
<?php else: ?>
    <ul class="list-unstyled mb-0 doc-list">
        <?php foreach ($documents as $doc): ?>
            <li>
                <i class="fa-regular <?= $doc['mime_type'] === 'application/pdf' ? 'fa-file-pdf' : 'fa-file-image' ?>"></i>
                <div class="min-w-0 flex-grow-1">
                    <a href="<?= e(url('/documents/' . $doc['id'] . '/preview')) ?>" target="_blank" rel="noopener" class="text-decoration-none fw-medium"><?= e($doc['original_name']) ?></a>
                    <div class="small text-secondary">
                        <?= e(Document::KIND_LABELS[$doc['kind']] ?? $doc['kind']) ?> · <?= e(number_format($doc['size_bytes'] / 1024, 0)) ?> KB · <?= e(fmt_datetime((string) $doc['created_at'])) ?>
                    </div>
                </div>
                <a href="<?= e(url('/documents/' . $doc['id'])) ?>" class="btn btn-sm btn-outline-secondary" title="ดาวน์โหลด" aria-label="ดาวน์โหลด <?= e($doc['original_name']) ?>"><i class="fa-solid fa-download"></i></a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
