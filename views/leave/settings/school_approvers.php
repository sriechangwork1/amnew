<?php
/** @var array $rows @var array $users @var array $old @var array $errors */
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
require __DIR__ . '/_tabs.php'; ?>
<form method="post" action="<?= e(url('/leave/settings/school-approvers')) ?>" class="panel mb-3">
    <?= csrf_field() ?>
    <h3 class="panel-title mb-1">เพิ่มหรือแก้ไข</h3>
    <p class="panel-sub mb-3">ผู้ที่อยู่ในรายการนี้ถือเป็น ผอ.โรงเรียน คำขอลาจะไม่ผ่านผู้บังคับบัญชาขั้นต้น</p>
    <div class="row g-3 align-items-start">
        <?php foreach (['user_id' => 'ผอ.โรงเรียน', 'approver_id' => 'ผู้อนุมัติ'] as $field => $label): ?>
        <div class="col-md-4">
            <label class="form-label fw-medium" for="<?= $field ?>"><?= e($label) ?></label>
            <select id="<?= $field ?>" name="<?= $field ?>" class="form-select <?= isset($errors[$field]) ? 'is-invalid' : '' ?>">
                <option value="">เลือก</option>
                <?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (string) ($old[$field] ?? '') === (string) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?>
            </select><?= $err($field) ?>
        </div>
        <?php endforeach; ?>
        <div class="col-md-4">
            <label class="form-label fw-medium" for="school_name">โรงเรียน</label>
            <input id="school_name" name="school_name" maxlength="150" class="form-control <?= isset($errors['school_name']) ? 'is-invalid' : '' ?>" value="<?= e($old['school_name'] ?? '') ?>"><?= $err('school_name') ?>
        </div>
    </div>
    <button class="btn btn-primary mt-3">บันทึก</button>
</form>
<section class="panel p-0 overflow-hidden">
    <table class="table align-middle mb-0">
        <thead><tr><th>โรงเรียน</th><th>ผอ.โรงเรียน</th><th>ผู้อนุมัติ</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td class="fw-medium"><?= e($r['school_name']) ?></td><td><?= e($r['full_name']) ?></td><td><?= e($r['approver_name']) ?></td>
                <td class="text-end"><form method="post" action="<?= e(url('/leave/settings/school-approvers/' . $r['user_id'] . '/delete')) ?>" data-confirm="นำ <?= e($r['full_name']) ?> ออกจากรายการ?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">นำออก</button></form></td></tr>
        <?php endforeach; ?>
        <?php if ($rows === []): ?><tr><td colspan="4" class="text-center text-secondary py-4">ยังไม่มีรายการ</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
