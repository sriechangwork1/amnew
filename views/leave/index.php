<?php
/** @var array $requests @var string $filter @var array $balance */
use App\Models\LeaveRequest;
$tabs = ['' => 'ทั้งหมด'] + array_combine(LeaveRequest::STATUSES, array_map(LeaveRequest::statusLabel(...), LeaveRequest::STATUSES));
ob_start(); ?>
<a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/leave/cancel')) ?>"><i class="fa-solid fa-rotate-left me-1"></i> ขอยกเลิกวันลา</a>
<a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/leave/requests/create?type=vacation')) ?>"><i class="fa-solid fa-umbrella-beach me-1"></i> ลาพักผ่อน</a>
<a class="btn btn-primary btn-sm" href="<?= e(url('/leave/requests/create')) ?>"><i class="fa-solid fa-plus me-1"></i> ลาป่วย ลากิจ ลาคลอด</a>
<?php $headerActions = ob_get_clean(); ?>

<div class="alert alert-light border small">
    <i class="fa-solid fa-umbrella-beach me-1"></i> วันลาพักผ่อนปีงบประมาณ <?= (int) $balance['year'] ?> คงเหลือ
    <strong><?= e(fmt_days($balance['remaining'])) ?></strong> จาก <?= e(fmt_days($balance['total'])) ?> วันทำการ (นับรวมคำขอที่รอพิจารณาแล้ว)
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="?status=<?= e($key) ?>" class="filter-chip <?= $filter === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-table>
            <thead><tr><th>เลขที่</th><th>วันที่ยื่น</th><th>ประเภท</th><th>ช่วงวันที่</th><th class="text-end">วันทำการ</th><th>สถานะ</th><th class="text-end">การดำเนินการ</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td class="fw-medium text-nowrap"><?= e(leave_no((int) $r['id'])) ?></td>
                    <td class="text-nowrap"><?= e(thai_date(substr((string) $r['created_at'], 0, 10))) ?></td>
                    <td><?= e(LeaveRequest::title($r)) ?></td>
                    <td><?= e(thai_date($r['start_date'])) ?> – <?= e(thai_date($r['end_date'])) ?></td>
                    <td class="text-end"><?= e(fmt_days($r['days'])) ?></td>
                    <td><?php require __DIR__ . '/_status.php'; ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($r['status'] === 'submitted' && $r['kind'] === 'leave'): ?>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/leave/requests/' . $r['id'] . '/edit')) ?>">แก้ไข</a>
                        <?php endif; ?>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/leave/requests/' . $r['id'])) ?>">ดู</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
