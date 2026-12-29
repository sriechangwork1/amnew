<?php
/** @var array $requests @var string $filter @var bool $isStaff @var string $pageTitle */
$tabs = [
    ''                => 'ทั้งหมด',
    'pending'         => 'รอตรวจสอบ',
    'officer_checked' => 'รอความเห็นชอบ',
    'reviewed'        => 'รออนุมัติ',
    'approved'        => 'อนุมัติแล้ว',
    'rejected'        => 'ไม่อนุมัติ',
    'cancelled'       => 'ยกเลิกแล้ว',
];
ob_start(); ?>
<a class="btn btn-primary btn-sm" href="<?= e(url('/vehicles/requests/create')) ?>"><i class="fa-solid fa-plus me-1"></i> ขอใช้ยานพาหนะ</a>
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
                    <th>ช่วงเวลาใช้งาน</th>
                    <th>ยานพาหนะ</th>
                    <th>สถานที่ไปราชการ</th>
                    <?php if ($isStaff): ?><th>ผู้ขอ</th><?php endif; ?>
                    <th>สถานะ</th>
                    <th class="text-end">ดู</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td class="fw-medium text-nowrap"><?= e(request_no((int) $r['id'])) ?></td>
                    <td>
                        <div class="fw-medium"><?= e(thai_date(substr($r['start_at'], 0, 10))) ?></div>
                        <div class="small text-secondary"><?= substr($r['start_at'], 0, 10) === substr($r['end_at'], 0, 10)
                            ? e(fmt_time_range(substr($r['start_at'], 11, 5), substr($r['end_at'], 11, 5)))
                            : 'ถึง ' . e(thai_date(substr($r['end_at'], 0, 10))) ?></div>
                    </td>
                    <td>
                        <div><?= e($r['vehicle_name']) ?></div>
                        <div class="small text-secondary"><?= e($r['vehicle_plate']) ?></div>
                    </td>
                    <td><?= e($r['destination']) ?></td>
                    <?php if ($isStaff): ?>
                        <td><?= e($r['requester_name']) ?><div class="small text-secondary"><?= e($r['requester_dept']) ?></div></td>
                    <?php endif; ?>
                    <td><span class="status-pill status-<?= e($r['status']) ?>"><?= e(status_label($r['status'])) ?></span></td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/vehicles/requests/' . $r['id'])) ?>">
                            <i class="fa-regular fa-eye"></i> รายละเอียด
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
