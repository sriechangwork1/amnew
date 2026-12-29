<?php /** Budget year picker. @var int $year @var int[] $years @var string $yearBase  url ending with "fy=" */ ?>
<div class="d-flex align-items-center gap-2 mb-3">
    <label for="fy" class="fw-medium">ปีงบประมาณ</label>
    <select id="fy" class="form-select form-select-sm w-auto" data-nav="<?= e($yearBase) ?>">
        <?php foreach (array_unique([$year, ...$years]) as $y): ?><option value="<?= (int) $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= (int) $y ?></option><?php endforeach; ?>
    </select>
</div>
