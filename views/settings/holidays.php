<?php /** @var array $holidays @var array $old @var array $errors */ ?>
<div class="row g-4">
    <div class="col-lg-5">
        <form method="post" action="<?= e(url('/settings/holidays')) ?>" class="panel">
            <?= csrf_field() ?>
            <h3 class="panel-title mb-1">เพิ่มหรือนำเข้าวันหยุด</h3>
            <p class="panel-sub mb-3">วางได้หลายบรรทัด บรรทัดละ 1 วัน: วันที่, ชื่อวันหยุด</p>
            <label class="visually-hidden" for="holidays">รายการวันหยุด</label>
            <textarea id="holidays" name="holidays" rows="8" class="form-control <?= isset($errors['holidays']) ? 'is-invalid' : '' ?>" placeholder="1/1/2570, วันขึ้นปีใหม่&#10;2027-04-13, วันสงกรานต์"><?= e($old['holidays'] ?? '') ?></textarea>
            <?php if (isset($errors['holidays'])): ?><div class="invalid-feedback d-block"><?= e($errors['holidays']) ?></div><?php endif; ?>
            <p class="small text-secondary mt-2">วันที่ซ้ำจะแก้ชื่อเดิม การแก้วันหยุดไม่เปลี่ยนจำนวนวันของใบลาที่ยื่นไปแล้ว</p>
            <button class="btn btn-primary">บันทึก</button>
        </form>
    </div>
    <div class="col-lg-7">
        <section class="panel p-0 overflow-hidden">
            <table class="table align-middle mb-0">
                <thead><tr><th>วันที่</th><th>ชื่อวันหยุด</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($holidays as $h): ?>
                    <tr><td class="text-nowrap"><?= e(thai_date($h['holiday_date'], true)) ?></td><td><?= e($h['name']) ?></td>
                        <td class="text-end"><form method="post" action="<?= e(url('/settings/holidays/delete')) ?>" data-confirm="ลบ <?= e($h['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="date" value="<?= e($h['holiday_date']) ?>"><button class="btn btn-sm btn-outline-danger">ลบ</button></form></td></tr>
                <?php endforeach; ?>
                <?php if ($holidays === []): ?><tr><td colspan="3" class="text-center text-secondary py-4">ยังไม่มีวันหยุด ระบบจะหักเฉพาะเสาร์และอาทิตย์</td></tr><?php endif; ?>
                </tbody>
            </table>
        </section>
    </div>
</div>
