<?php
/** @var array $requests @var bool $bulk */
use App\Models\LeaveRequest;
?>
<?php if ($requests === []): ?>
    <section class="panel empty-state"><i class="fa-regular fa-circle-check"></i><p>ไม่มีคำขอที่รอคุณพิจารณา</p></section>
<?php else: ?>
<form method="post" action="<?= e(url('/leave/grant')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="decision" value="">
    <section class="panel p-0 overflow-hidden mb-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <?php if ($bulk): ?><th><input type="checkbox" class="form-check-input" data-check-all="ids[]" aria-label="เลือกทั้งหมด"></th><?php endif; ?>
                        <th>เลขที่</th><th>ผู้ลา</th><th>ประเภท</th><th>ช่วงวันที่</th><th class="text-end">วันทำการ</th><th>ความเห็นที่ผ่านมา</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <?php if ($bulk): ?><td><input type="checkbox" class="form-check-input" name="ids[]" value="<?= (int) $r['id'] ?>" aria-label="เลือก <?= e(leave_no((int) $r['id'])) ?>"></td><?php endif; ?>
                        <td class="fw-medium text-nowrap"><?= e(leave_no((int) $r['id'])) ?></td>
                        <td><?= e($r['requester_name']) ?><div class="small text-secondary"><?= e($r['requester_dept']) ?></div></td>
                        <td><?= e(LeaveRequest::title($r)) ?></td>
                        <td><?= e(thai_date($r['start_date'])) ?> – <?= e(thai_date($r['end_date'])) ?></td>
                        <td class="text-end"><?= e(fmt_days($r['days'])) ?></td>
                        <td class="small"><?= e(implode(' / ', array_filter([$r['checker_comment'], $r['reviewer_comment']])) ?: '-') ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/leave/requests/' . $r['id'])) ?>">เปิดดู</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php if ($bulk): ?>
    <section class="panel">
        <label class="form-label fw-medium" for="remark">คำสั่ง / เหตุผล (ใช้กับทุกรายการที่เลือก)</label>
        <textarea id="remark" name="remark" rows="2" maxlength="1000" class="form-control mb-3"></textarea>
        <button type="button" class="btn btn-outline-danger" data-set-decision="reject">ไม่อนุมัติที่เลือก</button>
        <button type="button" class="btn btn-success" data-set-decision="approve">อนุมัติที่เลือก</button>
    </section>
    <?php endif; ?>
</form>
<?php endif; ?>
