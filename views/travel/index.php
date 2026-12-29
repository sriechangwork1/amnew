<?php
/** @var array $requests @var string $filter @var bool $isStaff @var string $pageTitle */
$tabs = [
    ''              => 'ทั้งหมด',
    'submitted'     => 'รอเจ้าหน้าที่',
    'clerk_checked' => 'รอผู้บังคับบัญชา',
    'reviewed'      => 'รออนุมัติ',
    'approved'      => 'อนุมัติแล้ว',
    'rejected'      => 'ไม่อนุมัติ',
    'cancelled'     => 'ยกเลิกแล้ว',
];
ob_start(); ?>
<?php if ($isStaff): ?>
    <button type="button" class="btn btn-outline-secondary btn-sm" data-print><i class="fa-solid fa-print me-1"></i> พิมพ์</button>
<?php endif; ?>
<a class="btn btn-primary btn-sm" href="<?= e(url('/travel/requests/create')) ?>"><i class="fa-solid fa-plus me-1"></i> เขียนขออนุญาตไปราชการ</a>
<?php $headerActions = ob_get_clean(); ?>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="?status=<?= e($key) ?>" class="filter-chip <?= $filter === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-table>
            <thead>
                <tr>
                    <th>เลขที่</th>
                    <th>วันที่ขออนุญาต</th>
                    <th>เรื่องราชการ</th>
                    <th>สถานที่</th>
                    <th>วันไปราชการ</th>
                    <th>พาหนะ</th>
                    <?php if ($isStaff): ?><th>ผู้ขออนุญาต</th><?php endif; ?>
                    <th>สถานะ</th>
                    <th class="text-end">ดู</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td class="fw-medium text-nowrap"><?= e(travel_no((int) $r['id'])) ?></td>
                    <td class="text-nowrap"><?= e(thai_date(substr((string) $r['created_at'], 0, 10))) ?></td>
                    <td class="fw-medium"><?= e($r['subject']) ?></td>
                    <td><?= e($r['destination']) ?></td>
                    <td class="small">
                        <?php foreach (array_filter(explode(',', (string) ($r['dates_csv'] ?? ''))) as $d): ?>
                            <div><?= e(thai_date($d)) ?></div>
                        <?php endforeach; ?>
                    </td>
                    <td class="small"><?= e($r['vehicle'] ?: '-') ?></td>
                    <?php if ($isStaff): ?>
                        <td><?= e($r['requester_name']) ?><div class="small text-secondary"><?= e($r['requester_dept']) ?></div></td>
                    <?php endif; ?>
                    <td><span class="status-pill status-<?= e($r['status']) ?>"><?= e(status_label($r['status'])) ?></span></td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/travel/requests/' . $r['id'])) ?>"><i class="fa-regular fa-eye"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
