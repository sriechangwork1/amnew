<?php /** @var array $accounts @var bool $ready @var array $old @var array $errors */
$oldId = (int) ($old['id'] ?? 0);
$fields = static function (int $id, array $a) use ($old, $errors, $oldId): void {
    $mine = $old !== [] && $oldId === $id;
    foreach (['name' => ['ชื่อบัญชี', 'text', 'เช่น Zoom สำนักงาน 1'], 'host_email' => ['อีเมลโฮสต์ใน Zoom', 'email', 'ต้องมีเมื่อให้ระบบสร้างห้อง']] as $key => [$label, $type, $hint]): ?>
        <div class="col-sm">
            <label class="form-label small" for="<?= $key . $id ?>"><?= e($label) ?></label>
            <input id="<?= $key . $id ?>" type="<?= $type ?>" name="<?= $key ?>" class="form-control <?= $mine && isset($errors[$key]) ? 'is-invalid' : '' ?>" value="<?= e($mine ? ($old[$key] ?? '') : ($a[$key] ?? '')) ?>" placeholder="<?= e($hint) ?>">
            <?php if ($mine && isset($errors[$key])): ?><div class="invalid-feedback"><?= e($errors[$key]) ?></div><?php endif; ?>
        </div>
    <?php endforeach;
}; ?>
<section class="panel mb-4">
    <div class="d-flex flex-wrap align-items-center gap-3">
        <h3 class="panel-title mb-0">สร้างห้องอัตโนมัติ</h3>
        <span class="status-pill status-<?= $ready ? 'approved' : 'pending' ?>"><?= $ready ? 'เปิดใช้งาน' : 'ยังไม่เปิดใช้งาน' ?></span>
        <?php if ($ready): ?><form method="post" class="ms-auto" action="<?= e(url('/zoom/settings/test')) ?>"><?= csrf_field() ?><button class="btn btn-outline-primary btn-sm">ทดสอบการเชื่อมต่อ</button></form><?php endif; ?>
    </div>
    <p class="text-secondary small mt-2 mb-0"><?= $ready
        ? 'เมื่ออนุมัติ ระบบจะสร้างห้องด้วยบัญชีที่มีอีเมลโฮสต์และส่งลิงก์ให้ผู้จอง ถ้าสร้างไม่สำเร็จ กดสร้างใหม่หรือวางลิงก์เองได้'
        : 'ตอนนี้เจ้าหน้าที่วางลิงก์เองหลังอนุมัติ ถ้าต้องการให้ระบบสร้างห้อง ให้ตั้งค่า ZOOM_* ใน .env ตามขั้นตอนใน README' ?></p>
</section>
<section class="panel">
    <h3 class="panel-title mb-1">บัญชี Zoom</h3>
    <p class="text-secondary small">1 รายการจัดประชุมได้ครั้งละ 1 ห้อง ถ้าสิทธิ์ของบัญชีจัดพร้อมกันได้ 2 ห้อง ให้เพิ่มอีเมลเดิมอีก 1 รายการโดยใช้ชื่ออื่น</p>
    <?php foreach ($accounts as $a): ?>
        <div class="border-top py-3 d-flex flex-wrap gap-3 align-items-end">
            <form method="post" action="<?= e(url('/zoom/settings/accounts')) ?>" class="row g-2 align-items-end flex-grow-1">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                <?php $fields((int) $a['id'], $a); ?>
                <div class="col-auto"><button class="btn btn-outline-primary">บันทึก</button></div>
            </form>
            <form method="post" action="<?= e(url("/zoom/settings/accounts/{$a['id']}/toggle")) ?>" class="d-inline-flex align-items-center gap-2 pb-2" data-confirm="<?= $a['is_active'] ? 'ปิดใช้งานบัญชีนี้หรือไม่?' : 'เปิดใช้งานบัญชีนี้หรือไม่?' ?>">
                <?= csrf_field() ?>
                <span class="small <?= $a['is_active'] ? 'text-success' : 'text-danger' ?>"><?= $a['is_active'] ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?></span>
                <button class="switch <?= $a['is_active'] ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $a['is_active'] ? 'true' : 'false' ?>" aria-label="สลับสถานะ <?= e($a['name']) ?>"><span></span></button>
            </form>
        </div>
    <?php endforeach; ?>
    <form method="post" action="<?= e(url('/zoom/settings/accounts')) ?>" class="border-top pt-3 row g-2 align-items-end">
        <?= csrf_field() ?>
        <?php $fields(0, []); ?>
        <div class="col-auto"><button class="btn btn-primary"><i class="fa-solid fa-plus me-1"></i> เพิ่มบัญชี</button></div>
    </form>
</section>
