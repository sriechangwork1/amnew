<?php
/** @var App\Models\User|null $user @var array $departments @var bool $thaidReady @var bool $isSelf @var array $logs @var int $duties @var ?string $temporaryPassword @var array $old @var array $errors */
$value = static fn (string $key, string $current): string => is_string($old[$key] ?? null) ? $old[$key] : $current;
$checked = static fn (string $key, bool $current): bool => $old === [] ? $current : isset($old[$key]);
$invalid = static fn (string $key): string => isset($errors[$key]) ? 'is-invalid' : '';
$error = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
$linked = $user?->thaidHash !== null && $user !== null;
$fields = [
    'full_name' => ['ชื่อ-สกุล', $user?->fullName, 150], 'department' => ['หน่วยงาน', $user?->department, 150],
    'position' => ['ตำแหน่ง', $user?->position, 150], 'email' => ['อีเมล (ใช้แจ้งผลการพิจารณา)', $user?->email, 150],
];
?>
<a class="btn btn-outline-secondary btn-sm mb-3" href="<?= e(url('/settings/users')) ?>"><i class="fa-solid fa-arrow-left"></i> กลับ</a>
<?php if ($temporaryPassword !== null): ?>
    <div class="alert alert-warning">
        รหัสผ่านชั่วคราวของ <?= e($user->username) ?>: <code class="fs-5 user-select-all"><?= e($temporaryPassword) ?></code>
        <div class="small mt-1">แสดงครั้งเดียว แจ้งเจ้าของบัญชีโดยตรง ระบบจะให้ตั้งรหัสผ่านใหม่เมื่อเข้าครั้งแรก</div>
    </div>
<?php endif; ?>
<div class="row g-4">
    <div class="col-lg-8">
        <form method="post" action="<?= e(url($user === null ? '/settings/users' : "/settings/users/{$user->id}")) ?>" class="panel" autocomplete="off" novalidate>
            <?= csrf_field() ?>
            <h3 class="panel-title mb-3">ข้อมูลผู้ใช้</h3>
            <div class="row g-3">
                <?php foreach ($fields as $name => [$label, $current, $max]): ?>
                    <div class="col-md-6">
                        <label class="form-label fw-medium" for="<?= $name ?>"><?= e($label) ?></label>
                        <input id="<?= $name ?>" name="<?= $name ?>" type="<?= $name === 'email' ? 'email' : 'text' ?>" maxlength="<?= $max ?>" class="form-control <?= $invalid($name) ?>" value="<?= e($value($name, (string) $current)) ?>" <?= $name === 'department' ? 'list="departments"' : '' ?>>
                        <?= $error($name) ?>
                    </div>
                <?php endforeach; ?>
                <datalist id="departments"><?php foreach ($departments as $d): ?><option value="<?= e($d) ?>"></option><?php endforeach; ?></datalist>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="role">สิทธิ์</label>
                    <select id="role" name="role" class="form-select <?= $invalid('role') ?>">
                        <?php foreach (['requester' => 'ผู้ใช้งาน', 'officer' => 'เจ้าหน้าที่ระบบ (ตั้งค่าได้ทุกเมนู)'] as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $value('role', $user?->role ?? 'requester') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('role') ?>
                </div>
                <div class="col-md-6 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" <?= $checked('is_active', $user?->active ?? true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">เปิดใช้งานบัญชี</label>
                    </div>
                </div>
            </div>
            <?php if ($duties > 0): ?><p class="small text-secondary mt-3 mb-0">ผู้ใช้นี้เป็นผู้เห็นชอบหรือผู้อนุมัติของ <?= $duties ?> คน ถ้าจะปิดบัญชี ให้เปลี่ยนผู้พิจารณาในเมนูตั้งค่าก่อน</p><?php endif; ?>

            <h3 class="panel-title mt-4 mb-3">วิธีเข้าสู่ระบบ</h3>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="username">ชื่อผู้ใช้</label>
                    <input id="username" name="username" maxlength="50" autocapitalize="none" class="form-control <?= $invalid('username') ?>" value="<?= e($value('username', (string) $user?->username)) ?>">
                    <?= $error('username') ?>
                    <div class="form-text">ตัวอังกฤษ ตัวเลข และ . _ -</div>
                    <div class="form-check mt-2">
                        <input class="form-check-input <?= $invalid('password_login') ?>" type="checkbox" id="password_login" name="password_login" value="1" <?= $checked('password_login', $user?->hasPassword() ?? true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="password_login">เข้าด้วยชื่อผู้ใช้และรหัสผ่านได้</label>
                    </div>
                    <?= $error('password_login') ?>
                    <?php if ($user === null || !$user->hasPassword()): ?><div class="form-text">ระบบจะออกรหัสผ่านชั่วคราวให้หลังบันทึก</div><?php endif; ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="pid">เลขประจำตัวประชาชน (สำหรับ ThaID)</label>
                    <input id="pid" name="pid" inputmode="numeric" maxlength="20" class="form-control <?= $invalid('pid') ?>" placeholder="<?= $linked ? 'กรอกเมื่อต้องการเปลี่ยน' : 'ไม่บังคับ' ?>">
                    <?= $error('pid') ?>
                    <div class="form-text"><?= $linked ? 'ผูกแล้ว ลงท้าย ' . e($user->thaidLast4) : 'ระบบเก็บเป็นรหัสที่ย้อนกลับไม่ได้ และแสดงเฉพาะ 4 หลักท้าย' ?></div>
                    <?php if ($linked): ?>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="unlink_thaid" name="unlink_thaid" value="1" <?= $checked('unlink_thaid', false) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="unlink_thaid">ยกเลิกการผูก ThaID</label>
                        </div>
                    <?php endif; ?>
                    <?php if (!$thaidReady): ?><div class="form-text text-warning-emphasis">ระบบยังไม่ได้เปิดใช้ ThaID</div><?php endif; ?>
                </div>
            </div>
            <button class="btn btn-primary px-4 mt-4">บันทึก</button>
        </form>
    </div>
    <?php if ($user !== null): ?>
    <div class="col-lg-4">
        <?php if ($user->hasPassword()): ?>
            <section class="panel mb-4">
                <h3 class="panel-title mb-2">รหัสผ่าน</h3>
                <?php if ($isSelf): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/password')) ?>">เปลี่ยนรหัสผ่านของฉัน</a>
                <?php else: ?>
                    <p class="small text-secondary">รหัสเดิมจะใช้ไม่ได้ทันที และผู้ใช้จะออกจากระบบทุกเครื่อง</p>
                    <form method="post" action="<?= e(url("/settings/users/{$user->id}/password")) ?>" data-confirm="ออกรหัสผ่านใหม่ให้ <?= e($user->fullName) ?>?"><?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm">ออกรหัสผ่านชั่วคราว</button></form>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <section class="panel">
            <h3 class="panel-title mb-2">ประวัติบัญชี</h3>
            <p class="small mb-2">เข้าระบบล่าสุด: <?= $user->lastLoginAt === null ? '-' : e(fmt_datetime($user->lastLoginAt)) . ' (' . ($user->lastLoginMethod === 'thaid' ? 'ThaID' : 'รหัสผ่าน') . ')' ?></p>
            <?php foreach ($logs as $log): ?>
                <p class="small text-secondary mb-2"><?= e(fmt_datetime($log['created_at'])) ?> · <?= e($log['actor_name']) ?><br><span class="text-body"><?= e($log['label']) ?></span></p>
            <?php endforeach; ?>
        </section>
    </div>
    <?php endif; ?>
</div>
