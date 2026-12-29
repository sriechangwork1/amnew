<?php /** @var bool $forced @var array $errors */ ?>
<div class="row justify-content-center"><div class="col-lg-6">
    <?php if ($forced): ?><div class="alert alert-warning">บัญชีนี้ยังใช้รหัสผ่านเริ่มต้น กรุณาตั้งรหัสผ่านใหม่ก่อนใช้งาน</div><?php endif; ?>
    <form method="post" action="<?= e(url('/password')) ?>" class="panel" novalidate>
        <?= csrf_field() ?>
        <?php foreach (['current_password' => ['รหัสผ่านปัจจุบัน', 'current-password'], 'new_password' => ['รหัสผ่านใหม่ (อย่างน้อย 10 ตัวอักษร)', 'new-password'], 'new_password_confirm' => ['ยืนยันรหัสผ่านใหม่', 'new-password']] as $field => [$label, $auto]): ?>
            <div class="mb-3">
                <label class="form-label fw-medium" for="<?= $field ?>"><?= e($label) ?></label>
                <input id="<?= $field ?>" name="<?= $field ?>" type="password" autocomplete="<?= $auto ?>" class="form-control <?= isset($errors[$field]) ? 'is-invalid' : '' ?>" required>
                <?php if (isset($errors[$field])): ?><div class="invalid-feedback"><?= e($errors[$field]) ?></div><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <button class="btn btn-primary px-4">เปลี่ยนรหัสผ่าน</button>
    </form>
</div></div>
