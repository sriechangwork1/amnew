<?php
/** @var array $rows @var int $year @var int[] $years */
require __DIR__ . '/_tabs.php';
$yearBase = url('/leave/settings/balances?fy=');
require dirname(__DIR__) . '/_year.php'; ?>
<form method="post" action="<?= e(url('/leave/settings/balances')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="fy" value="<?= $year ?>">
    <section class="panel p-0 overflow-hidden mb-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>ชื่อ-สกุล</th><th>หน่วยงาน</th><th>สะสม (วัน)</th><th>ประจำปี (วัน)</th><th class="text-end">รวม</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="fw-medium"><?= e($r['full_name']) ?><?php if ($r['is_default']): ?> <span class="equip-tag">ค่าเริ่มต้น</span><?php endif; ?></td>
                        <td class="small text-secondary"><?= e($r['department']) ?></td>
                        <?php foreach (['carried' => 'สะสม', 'annual' => 'ประจำปี'] as $c => $label): ?>
                            <td><input type="number" min="0" max="999" step="0.5" name="<?= $c ?>[<?= $r['id'] ?>]" value="<?= e(fmt_days($r[$c])) ?>" class="form-control form-control-sm day-input" aria-label="<?= e("{$label}ของ {$r['full_name']}") ?>"></td>
                        <?php endforeach; ?>
                        <td class="text-end"><?= e(fmt_days($r['total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <button class="btn btn-primary px-4">บันทึกวันลาสะสม</button>
</form>
