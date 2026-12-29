<?php
/** @var array $bookings @var string $filter @var bool $isOfficer @var App\Models\User $user */
$tabs = ['' => 'ทั้งหมด', 'pending' => 'รออนุมัติ', 'approved' => 'อนุมัติแล้ว'] + ($isOfficer ? ['nolink' => 'รอใส่ลิงก์'] : []) + ['rejected' => 'ไม่อนุมัติ', 'cancelled' => 'ยกเลิกแล้ว'];
ob_start(); ?>
<a class="btn btn-primary btn-sm" href="<?= e(url('/zoom/create')) ?>"><i class="fa-solid fa-plus me-1"></i> ขอจอง Zoom</a>
<?php $headerActions = ob_get_clean(); ?>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="?status=<?= e($key) ?>" class="filter-chip <?= $filter === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-table>
            <thead><tr><th>วันที่ / เวลา</th><th>ชื่อการประชุม</th><th>ผู้จอง</th><th>บัญชี Zoom</th><th>สถานะ</th><th class="text-end">การดำเนินการ</th></tr></thead>
            <tbody>
            <?php foreach ($bookings as $b): ?>
                <tr>
                    <td>
                        <div class="fw-medium"><?= e(thai_date($b['date'])) ?></div>
                        <div class="small text-secondary"><?= e(fmt_time_range($b['start'], $b['end'])) ?></div>
                    </td>
                    <td>
                        <a href="<?= e(url('/zoom/' . $b['id'])) ?>" class="link-dark fw-medium text-decoration-none"><?= e($b['topic']) ?></a>
                        <div class="small text-secondary"><?= e($b['purpose']) ?></div>
                    </td>
                    <td><div><?= e($b['requester_name']) ?></div><div class="small text-secondary"><?= e($b['organization']) ?></div></td>
                    <td><?= e($b['account_name']) ?></td>
                    <td>
                        <span class="status-pill status-<?= e($b['status']) ?>"><?= e(status_label($b['status'])) ?></span>
                        <?php if ($b['status'] === 'approved'): ?>
                            <div class="small text-secondary mt-1"><i class="fa-solid <?= $b['join_url'] ? 'fa-link' : 'fa-hourglass-half' ?> me-1"></i><?= $b['join_url'] ? 'มีลิงก์แล้ว' : 'รอลิงก์' ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($isOfficer && $b['status'] === 'pending'): ?>
                            <button type="button" class="btn btn-sm btn-success" data-decide="approve" data-action="<?= e(url("/zoom/{$b['id']}/approve")) ?>">อนุมัติ</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-decide="reject" data-action="<?= e(url("/zoom/{$b['id']}/reject")) ?>">ไม่อนุมัติ</button>
                        <?php else: ?>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/zoom/' . $b['id'])) ?>">ดูรายละเอียด</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
