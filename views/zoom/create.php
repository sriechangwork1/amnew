<?php
/** @var App\Models\User $user @var array $departments @var array $accounts @var string $date @var array $old @var array $errors */
[$from, $to] = config('zoom.hours');
$times = [];
for ($t = $from * 60; $t <= $to * 60; $t += 30) {
    $times[] = sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
}
$pick = static fn (string $key, string $default = ''): string => is_string($old[$key] ?? null) ? $old[$key] : $default;
$period = $pick('period', $old === [] ? 'morning' : 'custom');
$bad = static fn (string $key): string => isset($errors[$key]) ? 'is-invalid' : '';
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
?>
<?php if ($accounts === []): ?><div class="alert alert-warning">ยังไม่มีบัญชี Zoom ที่เปิดใช้งาน จึงยังจองไม่ได้ กรุณาแจ้งเจ้าหน้าที่ระบบ</div><?php endif; ?>
<form method="post" action="<?= e(url('/zoom')) ?>" class="row g-4" data-period-form novalidate>
    <?= csrf_field() ?>
    <div class="col-lg-8">
        <div class="panel">
            <h3 class="panel-title mb-3">ข้อมูลการประชุม</h3>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label fw-medium" for="topic">ชื่อการประชุม</label>
                    <input id="topic" name="topic" class="form-control <?= $bad('topic') ?>" maxlength="200" value="<?= e($pick('topic')) ?>" placeholder="เช่น ประชุมชี้แจงแนวทางการดำเนินงาน" required>
                    <?= $err('topic') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="purpose">ใช้ Zoom Meeting สำหรับ</label>
                    <select id="purpose" name="purpose" class="form-select <?= $bad('purpose') ?>" required>
                        <option value="">เลือก</option>
                        <?php foreach (config('zoom.purposes') as $p): ?><option <?= $pick('purpose') === $p ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
                    </select>
                    <?= $err('purpose') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="date">วันที่ประชุม</label>
                    <input id="date" type="date" name="date" class="form-control <?= $bad('date') ?>" value="<?= e($pick('date', $date)) ?>" min="<?= e(date('Y-m-d')) ?>" required>
                    <?= $err('date') ?>
                </div>
                <?php require __DIR__ . '/../partials/_period.php'; ?>
                <?php foreach (['start' => ['เวลาเริ่มประชุม', array_slice($times, 0, -1), '09:00'], 'end' => ['เวลาจบการประชุม', array_slice($times, 1), '12:00']] as $key => [$label, $options, $default]): ?>
                    <div class="col-md-6" data-period-custom>
                        <label class="form-label fw-medium" for="<?= $key ?>"><?= e($label) ?></label>
                        <select id="<?= $key ?>" name="<?= $key ?>" class="form-select <?= $bad($key) ?>" required>
                            <?php foreach ($options as $t): ?><option value="<?= e($t) ?>" <?= $pick($key, $default) === $t ? 'selected' : '' ?>><?= e(str_replace(':', '.', $t)) ?> น.</option><?php endforeach; ?>
                        </select>
                        <?= $err($key) ?>
                    </div>
                <?php endforeach; ?>
                <div class="col-12">
                    <label class="form-label fw-medium" for="account_id">บัญชี Zoom</label>
                    <select id="account_id" name="account_id" class="form-select <?= $bad('account_id') ?>">
                        <option value="0">ให้ระบบเลือกบัญชีที่ว่าง (แนะนำ)</option>
                        <?php foreach ($accounts as $a): ?><option value="<?= (int) $a['id'] ?>" <?= $pick('account_id') === (string) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
                    </select>
                    <?= $err('account_id') ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="panel mb-3">
            <h3 class="panel-title mb-3">ข้อมูลผู้จอง</h3>
            <p class="mb-1 fw-medium"><?= e($user->fullName) ?></p>
            <?php if ($user->email !== ''): ?>
                <p class="small text-secondary">ระบบจะส่งลิงก์ไปที่ <?= e($user->email) ?></p>
            <?php else: ?>
                <p class="small text-danger">บัญชีของคุณยังไม่มีอีเมล ให้กลับมาดูลิงก์ในหน้านี้หลังอนุมัติ หรือแจ้งเจ้าหน้าที่ให้เพิ่มอีเมล</p>
            <?php endif; ?>
            <label class="form-label fw-medium" for="organization">หน่วยงาน / โรงเรียน</label>
            <input id="organization" name="organization" class="form-control <?= $bad('organization') ?>" list="organizations" maxlength="150" value="<?= e($pick('organization', $user->department)) ?>" required>
            <datalist id="organizations"><?php foreach ($departments as $d): ?><option value="<?= e($d) ?>"></option><?php endforeach; ?></datalist>
            <?= $err('organization') ?>
            <label class="form-label fw-medium mt-3" for="phone">หมายเลขโทรศัพท์</label>
            <input id="phone" type="tel" name="phone" class="form-control <?= $bad('phone') ?>" maxlength="30" value="<?= e($pick('phone')) ?>" required>
            <?= $err('phone') ?>
            <label class="form-label fw-medium mt-3" for="line_id">Line ID</label>
            <input id="line_id" name="line_id" class="form-control <?= $bad('line_id') ?>" maxlength="50" value="<?= e($pick('line_id')) ?>" required>
            <?= $err('line_id') ?>
        </div>
        <div class="panel">
            <p class="small text-secondary mb-3"><i class="fa-solid fa-circle-info me-1"></i> เมื่อเจ้าหน้าที่อนุมัติและมีลิงก์แล้วจะส่งให้ทางอีเมล</p>
            <button class="btn btn-primary w-100 py-2 fw-medium" <?= $accounts !== [] ? '' : 'disabled' ?>>ส่งคำขอจอง Zoom</button>
            <a href="<?= e(url('/zoom/schedule')) ?>" class="btn btn-outline-secondary w-100 mt-2">ดูเวลาที่ว่าง</a>
        </div>
    </div>
</form>
