<?php
/** @var array $result @var array $filters @var int $page @var int $pages @var string $query */
use App\Models\LeaveRequest;
ob_start(); ?>
<a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/leave/register.xlsx?' . $query)) ?>"><i class="fa-solid fa-file-excel me-1"></i> Excel</a>
<a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/leave/register.pdf?' . $query)) ?>"><i class="fa-solid fa-file-pdf me-1"></i> PDF</a>
<?php $headerActions = ob_get_clean();
$select = static function (string $name, string $all, array $options) use ($filters): void { ?>
    <select name="<?= e($name) ?>" class="form-select form-select-sm" aria-label="<?= e($all) ?>">
        <option value=""><?= e($all) ?></option>
        <?php foreach ($options as $key => $label): ?><option value="<?= e($key) ?>" <?= $filters[$name] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
<?php }; ?>
<form method="get" class="panel mb-3 filter-bar">
    <input name="q" class="form-control form-control-sm" placeholder="ชื่อ หน่วยงาน หรือเลขที่ LV" aria-label="ค้นหา" maxlength="100" value="<?= e($filters['q']) ?>">
    <?php $select('kind', 'ทุกรายการ', ['leave' => 'การลา', 'cancel' => 'การยกเลิกวันลา']);
    $select('type', 'ทุกประเภท', LeaveRequest::TYPES);
    $select('status', 'ทุกสถานะ', array_combine(LeaveRequest::STATUSES, array_map(LeaveRequest::statusLabel(...), LeaveRequest::STATUSES))); ?>
    <input type="date" name="from" class="form-control form-control-sm" aria-label="ลาตั้งแต่วันที่" value="<?= e($filters['from'] ?? '') ?>">
    <input type="date" name="to" class="form-control form-control-sm" aria-label="ถึงวันที่" value="<?= e($filters['to'] ?? '') ?>">
    <button class="btn btn-primary btn-sm">ค้นหา</button>
    <a class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center" href="<?= e(url('/leave/register')) ?>">ล้าง</a>
</form>
<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>เลขที่</th><th>วันที่ยื่น</th><th>ผู้ลา</th><th>ประเภท</th><th>ช่วงวันที่</th><th class="text-end">วันทำการ</th><th>ผู้อนุมัติ</th><th>สถานะ</th></tr></thead>
            <tbody>
            <?php foreach ($result['rows'] as $r): ?>
                <tr>
                    <td class="text-nowrap"><a class="fw-medium text-decoration-none" href="<?= e(url('/leave/requests/' . $r['id'])) ?>"><?= e(leave_no((int) $r['id'])) ?></a></td>
                    <td class="text-nowrap"><?= e(thai_date(substr((string) $r['created_at'], 0, 10))) ?></td>
                    <td><?= e($r['requester_name']) ?><div class="small text-secondary"><?= e($r['requester_dept']) ?></div></td>
                    <td><?= e(LeaveRequest::title($r)) ?></td>
                    <td><?= e(thai_date($r['start_date'])) ?> – <?= e(thai_date($r['end_date'])) ?></td>
                    <td class="text-end"><?= e(fmt_days($r['days'])) ?></td>
                    <td><?= e($r['approver_name']) ?></td>
                    <td><?php require __DIR__ . '/_status.php'; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($result['rows'] === []): ?><tr><td colspan="8" class="text-center text-secondary py-4">ไม่พบรายการ</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<nav class="d-flex justify-content-between align-items-center mt-3" aria-label="แบ่งหน้า">
    <span class="small text-secondary">ทั้งหมด <?= number_format($result['total']) ?> รายการ · หน้า <?= $page ?> จาก <?= $pages ?></span>
    <div class="d-flex gap-2">
        <?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="?<?= e($query . '&page=' . ($page - 1)) ?>">ก่อนหน้า</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-secondary" href="?<?= e($query . '&page=' . ($page + 1)) ?>">ถัดไป</a><?php endif; ?>
    </div>
</nav>
