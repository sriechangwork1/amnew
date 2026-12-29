<?php /** @var string $tab */ ?>
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach (['staff' => 'เจ้าหน้าที่การลา', 'assign' => 'ผู้เห็นชอบ / ผู้อนุมัติ', 'delegates' => 'ผู้ปฏิบัติราชการแทน', 'school-approvers' => 'ผู้อนุมัติ ผอ.โรงเรียน', 'balances' => 'วันลาสะสม'] as $key => $label): ?>
        <a href="<?= e(url('/leave/settings/' . $key)) ?>" class="filter-chip <?= $tab === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="<?= e(url('/settings/budget-years')) ?>" class="filter-chip">ปีงบประมาณ</a>
    <a href="<?= e(url('/settings/holidays')) ?>" class="filter-chip">วันหยุดราชการ</a>
</div>
