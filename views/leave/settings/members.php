<?php /** @var string $tab @var string $title @var string $hint @var array $users @var int[] $members */ require __DIR__ . '/_tabs.php'; ?>
<form method="post" action="<?= e(url('/leave/settings/' . $tab)) ?>" class="panel">
    <?= csrf_field() ?>
    <h3 class="panel-title"><?= e($title) ?></h3>
    <p class="panel-sub mb-3"><?= e($hint) ?></p>
    <div class="check-grid mb-3">
        <?php foreach ($users as $u): ?>
            <label class="service-chip"><input type="checkbox" name="members[]" value="<?= (int) $u['id'] ?>" <?= in_array($u['id'], $members, true) ? 'checked' : '' ?>>
                <span><?= e($u['full_name']) ?><span class="d-block small text-secondary"><?= e($u['department']) ?></span></span></label>
        <?php endforeach; ?>
    </div>
    <button class="btn btn-primary px-4">บันทึกการตั้งค่า</button>
</form>
