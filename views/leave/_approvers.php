<?php
/** Approver panel shared by the leave and cancellation forms.
 *  @var ?array $assignment @var ?array $school @var array $delegates @var bool $skipChecked @var string $approverOverride @var callable $err @var callable $invalid */
?>
<div class="panel mb-3">
    <h3 class="panel-title mb-3">ผู้พิจารณาของคุณ</h3>
    <?php if ($school !== null): ?>
        <dl class="detail-grid mb-0">
            <dt>โรงเรียน</dt><dd><?= e($school['school_name']) ?></dd>
            <dt>ผู้อนุมัติ</dt><dd><?= e($school['approver_name']) ?></dd>
        </dl>
        <p class="small text-secondary mt-3 mb-0">คำขอของ ผอ.โรงเรียนไม่ผ่านผู้บังคับบัญชาขั้นต้น</p>
        <?= $err('approver_id') ?>
    <?php else: ?>
        <?php if (($assignment['reviewer_id'] ?? null) === null && ($assignment['approver_id'] ?? null) === null): ?>
            <div class="alert alert-warning small">ยังไม่ได้กำหนดผู้บังคับบัญชาของคุณ กรุณาติดต่อเจ้าหน้าที่</div>
        <?php else: ?>
            <dl class="detail-grid mb-3">
                <dt>ผู้บังคับบัญชาขั้นต้น</dt><dd><?= e($assignment['reviewer_name'] ?? '-') ?></dd>
                <dt>ผู้อนุมัติ</dt><dd><?= e($assignment['approver_name'] ?? '-') ?></dd>
            </dl>
        <?php endif; ?>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="skip_reviewer" id="skip_reviewer" <?= $skipChecked ? 'checked' : '' ?>>
            <label class="form-check-label" for="skip_reviewer">
                ไม่ต้องผ่านผู้บังคับบัญชาขั้นต้น
                <span class="d-block small text-secondary">เลือกกรณีผู้บังคับบัญชาขั้นต้นไม่ได้ปฏิบัติราชการ</span>
            </label>
        </div>
        <label class="form-label fw-medium" for="approver_id">เลือกผู้อนุมัติ (ปกติไม่ต้องเลือก)</label>
        <select id="approver_id" name="approver_id" class="form-select <?= $invalid('approver_id') ?>">
            <option value="">ใช้ผู้อนุมัติตามที่กำหนดไว้</option>
            <?php foreach ($delegates as $d): ?>
                <option value="<?= (int) $d['id'] ?>" <?= $approverOverride === (string) $d['id'] ? 'selected' : '' ?>><?= e($d['full_name']) ?> (<?= e($d['department']) ?>)</option>
            <?php endforeach; ?>
        </select>
        <div class="form-text">ใช้เมื่อผู้อนุมัติปกติไม่อยู่ เลือกได้เฉพาะผู้ปฏิบัติราชการแทน</div>
        <?= $err('approver_id') ?>
    <?php endif; ?>
</div>
