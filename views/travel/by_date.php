<?php
/** @var array $requests @var string $date @var string $pageTitle */
ob_start(); ?>
<button type="button" class="btn btn-outline-secondary btn-sm" data-print><i class="fa-solid fa-print me-1"></i> พิมพ์</button>
<?php $headerActions = ob_get_clean(); ?>

<form method="get" class="panel mb-3 d-flex flex-wrap align-items-end gap-3">
    <div>
        <label class="form-label fw-medium mb-1" for="date">เลือกวันที่</label>
        <input id="date" type="date" name="date" value="<?= e($date) ?>" class="form-control">
    </div>
    <button class="btn btn-primary btn-sm">แสดงรายการ</button>
    <span class="text-secondary small ms-auto">วันที่ <?= e(thai_date($date, true)) ?></span>
</form>

<section class="panel p-0 overflow-hidden">
    <?php if ($requests === []): ?>
        <div class="empty-state"><i class="fa-regular fa-calendar"></i><p>ไม่มีการไปราชการที่ได้รับอนุมัติในวันนี้</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr><th>เลขที่</th><th>ผู้ขออนุญาต</th><th>เรื่องราชการ</th><th>สถานที่</th><th>พาหนะ</th><th>ผู้อนุมัติ</th></tr>
            </thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td><a href="<?= e(url('/travel/requests/' . $r['id'])) ?>" class="text-decoration-none fw-medium"><?= e(travel_no((int) $r['id'])) ?></a></td>
                    <td><?= e($r['requester_name']) ?><div class="small text-secondary"><?= e($r['requester_dept']) ?></div></td>
                    <td><?= e($r['subject']) ?></td>
                    <td><?= e($r['destination']) ?></td>
                    <td class="small"><?= e($r['vehicle'] ?: '-') ?></td>
                    <td><?= e($r['approver_name'] ?? '-') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
