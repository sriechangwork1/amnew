<?php
/** @var array $requests @var string $date */
use App\Models\LeaveRequest;
ob_start(); ?>
<button type="button" class="btn btn-outline-secondary btn-sm" data-print><i class="fa-solid fa-print me-1"></i> พิมพ์</button>
<?php $headerActions = ob_get_clean(); ?>
<form method="get" class="panel mb-3 d-flex flex-wrap align-items-end gap-3">
    <div>
        <label class="form-label fw-medium mb-1" for="date">เลือกวันที่</label>
        <input id="date" type="date" name="date" value="<?= e($date) ?>" class="form-control">
    </div>
    <button class="btn btn-primary btn-sm">แสดงรายการ</button>
</form>
<p class="fw-medium">วันที่ <?= e(thai_date($date, true)) ?> · ลา <?= count($requests) ?> คน</p>
<section class="panel p-0 overflow-hidden">
    <?php if ($requests === []): ?>
        <div class="empty-state"><i class="fa-regular fa-calendar"></i><p>ไม่มีผู้ลาในวันนี้</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>เลขที่</th><th>ผู้ลา</th><th>ประเภท</th><th>ช่วงวันที่</th><th class="text-end">วันทำการ</th><th>ผู้รับมอบงาน</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td><a href="<?= e(url('/leave/requests/' . $r['id'])) ?>" class="text-decoration-none fw-medium"><?= e(leave_no((int) $r['id'])) ?></a></td>
                    <td><?= e($r['requester_name']) ?><div class="small text-secondary"><?= e($r['requester_dept']) ?></div></td>
                    <td><?= e(LeaveRequest::title($r)) ?></td>
                    <td><?= e(thai_date($r['start_date'])) ?> – <?= e(thai_date($r['end_date'])) ?></td>
                    <td class="text-end"><?= e(fmt_days($r['days'])) ?></td>
                    <td><?= e($r['handover_name'] ?? '-') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
