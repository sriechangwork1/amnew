<?php /** @var string|null $error */ /** @var array $old */ /** @var bool $thaid */ ?>
<div class="login-wrap">
    <div class="login-hero">
        <div class="brand-mark brand-mark-lg"><i class="fa-solid fa-building-columns"></i></div>
        <p class="eyebrow mt-4"><?= e(config('app.office')) ?></p>
        <h1 class="login-title">ระบบงานสำนักงาน</h1>
        <p class="login-lead">จองห้องประชุม จอง Zoom ขอใช้รถ ขอไปราชการ และขอลา ติดตามสถานะการอนุมัติได้ในที่เดียว</p>
        <ul class="login-modules">
            <?php foreach (['rooms', 'zoom', 'vehicles', 'travel', 'leave'] as $key): ?>
                <li data-module="<?= $key ?>"><span class="module-icon"><i class="<?= e(config("modules.{$key}.icon")) ?>"></i></span> <?= e(config("modules.{$key}.name")) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="login-card">
        <h2 class="h4 fw-semibold mb-1">เข้าสู่ระบบ</h2>
        <p class="text-secondary small mb-4">ใช้ชื่อผู้ใช้และรหัสผ่านของหน่วยงาน</p>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2 small" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/login')) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="username" class="form-label small fw-medium">ชื่อผู้ใช้</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-regular fa-user"></i></span>
                    <input id="username" name="username" class="form-control" value="<?= e($old['username'] ?? '') ?>"
                           autocomplete="username" maxlength="50" required autofocus>
                </div>
            </div>
            <div class="mb-4">
                <label for="password" class="form-label small fw-medium">รหัสผ่าน</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                    <input id="password" type="password" name="password" class="form-control"
                           autocomplete="current-password" maxlength="255" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">เข้าสู่ระบบ</button>
        </form>
        <?php if ($thaid): ?>
            <div class="login-or"><span>หรือ</span></div>
            <a class="btn btn-outline-secondary w-100 py-2 fw-medium" href="<?= e(url('/auth/thaid')) ?>"><i class="fa-solid fa-id-card"></i> เข้าสู่ระบบด้วย ThaID</a>
        <?php endif; ?>
    </div>
</div>
