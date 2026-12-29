<?php
/** @var array $years @var array $current @var array $today @var array $old @var array $errors */
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
$values = $old !== [] ? $old : ['fiscal_year' => $today['year'], 'start_date' => $today['start'], 'end_date' => $today['end']];
?>
<div class="alert alert-light border">ปีที่แสดงเป็นค่าเริ่มต้นในรายงาน: <strong><?= (int) $current['year'] ?></strong> · วันนี้อยู่ในปีงบประมาณ <strong><?= (int) $today['year'] ?></strong> (<?= e(thai_date($today['start'], true)) ?> ถึง <?= e(thai_date($today['end'], true)) ?>)</div>
<div class="row g-4">
    <div class="col-lg-5">
        <form method="post" action="<?= e(url('/settings/budget-years')) ?>" class="panel">
            <?= csrf_field() ?>
            <h3 class="panel-title mb-3">กำหนดปีงบประมาณ</h3>
            <?php foreach (['fiscal_year' => ['ปีงบประมาณ (พ.ศ.)', 'number'], 'start_date' => ['วันเริ่มต้น', 'date'], 'end_date' => ['วันสิ้นสุด', 'date']] as $field => [$label, $inputType]): ?>
                <div class="mb-3"><label class="form-label fw-medium" for="<?= $field ?>"><?= e($label) ?></label>
                    <input id="<?= $field ?>" name="<?= $field ?>" type="<?= $inputType ?>" class="form-control <?= isset($errors[$field]) ? 'is-invalid' : '' ?>" value="<?= e($values[$field] ?? '') ?>"><?= $err($field) ?></div>
            <?php endforeach; ?>
            <div class="form-check mb-3"><input id="is_current" type="checkbox" name="is_current" class="form-check-input" <?= isset($old['is_current']) ? 'checked' : '' ?>><label for="is_current" class="form-check-label">ใช้เป็นปีปัจจุบันในรายงาน</label></div>
            <button class="btn btn-primary">บันทึก</button>
        </form>
    </div>
    <div class="col-lg-7">
        <section class="panel p-0 overflow-hidden mb-3">
            <table class="table align-middle mb-0">
                <thead><tr><th>ปี</th><th>ช่วงวันที่</th><th></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($years as $y): ?>
                    <tr><td class="fw-medium"><?= $y['year'] ?></td><td><?= e(thai_date($y['start'], true)) ?> ถึง <?= e(thai_date($y['end'], true)) ?></td><td><?= $y['current'] ? '<span class="status-pill status-approved">ปีปัจจุบัน</span>' : '' ?></td>
                        <td class="text-end"><form method="post" action="<?= e(url('/settings/budget-years/' . $y['year'] . '/delete')) ?>" data-confirm="ลบการกำหนดปี <?= $y['year'] ?>?"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">ลบ</button></form></td></tr>
                <?php endforeach; ?>
                <?php if ($years === []): ?><tr><td colspan="4" class="text-center text-secondary py-4">ยังไม่ได้กำหนด ระบบคำนวณจากเดือนเริ่มต้น (เดือน <?= (int) config('app.budget_year_start_month') ?>)</td></tr><?php endif; ?>
                </tbody>
            </table>
        </section>
        <p class="small text-secondary">สิทธิ์และสถิติการลาคิดตามช่วงวันที่ของปี ส่วน "ปีปัจจุบัน" มีผลเฉพาะปีที่เลือกไว้ให้ในรายงาน</p>
    </div>
</div>
