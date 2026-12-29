<?php
/** @var array $leave @var array $cancellations @var array $old @var array $errors @var ?array $assignment @var ?array $school @var array $delegates */
use App\Models\LeaveRequest;
$pick = static fn (string $key, string $default = ''): string => is_scalar($old[$key] ?? null) ? (string) $old[$key] : $default;
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
$invalid = static fn (string $key): string => isset($errors[$key]) ? 'is-invalid' : '';
$skipChecked = isset($old['skip_reviewer']);
$approverOverride = $pick('approver_id');
?>
<form method="post" action="<?= e(url('/leave/cancel')) ?>" class="row g-4" novalidate data-leave-form data-days-url="<?= e(url('/leave/requests/days')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="ref_leave_id" value="<?= (int) $leave['id'] ?>">
    <div class="col-lg-7">
        <div class="panel">
            <h3 class="panel-title mb-3">การลาที่ได้รับอนุมัติ <?= e(leave_no((int) $leave['id'])) ?></h3>
            <dl class="detail-grid mb-4">
                <dt>ประเภท</dt><dd><?= e(LeaveRequest::TYPES[$leave['leave_type']]) ?></dd>
                <dt>ลาตั้งแต่ / ถึง</dt><dd><?= e(thai_date($leave['start_date'], true)) ?> ถึง <?= e(thai_date($leave['end_date'], true)) ?></dd>
                <dt>มีกำหนด</dt><dd><?= e(fmt_days($leave['days'])) ?> วันทำการ</dd>
                <?php foreach ($cancellations as $c): ?>
                    <dt>ขอยกเลิกไว้แล้ว</dt><dd><?= e(thai_date($c['start_date'])) ?> – <?= e(thai_date($c['end_date'])) ?> (<?= e(LeaveRequest::statusLabel($c['status'])) ?>)</dd>
                <?php endforeach; ?>
            </dl>
            <?= $err('ref_leave_id') ?><?= $err('leave_type') ?>
            <div class="row g-3">
                <?php foreach (['start_date' => 'จึงขอยกเลิกวันลาตั้งแต่วันที่', 'end_date' => 'ถึงวันที่'] as $field => $label): ?>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="<?= $field ?>"><?= e($label) ?></label>
                    <input id="<?= $field ?>" type="date" name="<?= $field ?>" min="<?= e($leave['start_date']) ?>" max="<?= e($leave['end_date']) ?>" class="form-control <?= $invalid($field) ?>" value="<?= e($pick($field, (string) $leave[$field])) ?>" required>
                    <?= $err($field) ?>
                </div>
                <?php endforeach; ?>
                <div class="col-12"><div class="day-count">จำนวน <strong data-days>-</strong> วันทำการ</div></div>
                <div class="col-12">
                    <label class="form-label fw-medium" for="reason">เนื่องจาก (ถ้ามี)</label>
                    <textarea id="reason" name="reason" rows="2" maxlength="500" class="form-control <?= $invalid('reason') ?>"><?= e($pick('reason')) ?></textarea>
                    <?= $err('reason') ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <?php require __DIR__ . '/_approvers.php'; ?>
        <div class="panel">
            <button class="btn btn-primary w-100 py-2 fw-medium">ส่งคำขอยกเลิกวันลา</button>
            <a href="<?= e(url('/leave/cancel')) ?>" class="btn btn-outline-secondary w-100 mt-2">กลับโดยไม่บันทึก</a>
        </div>
    </div>
</form>
