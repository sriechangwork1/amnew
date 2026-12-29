<?php /** Generic report. @var string $title @var string $subtitle @var string[] $headers @var array $rows  numbers are right-aligned */
require __DIR__ . '/_style.php';
$numeric = [];
foreach ($rows as $row) {
    foreach (array_values($row) as $i => $v) {
        $numeric[$i] = ($numeric[$i] ?? false) || is_int($v) || is_float($v);
    }
}
?>
<div class="band">&nbsp;</div>
<h1><?= e($title) ?></h1>
<div class="sub"><?= e(config('app.office')) ?><?= $subtitle !== '' ? ' · ' . e($subtitle) : '' ?></div>
<table class="grid">
    <thead><tr><?php foreach ($headers as $i => $h): ?><th class="<?= ($numeric[$i] ?? false) ? 'num' : '' ?>"><?= e($h) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
        <tr><?php foreach (array_values($row) as $i => $v): ?><td class="<?= ($numeric[$i] ?? false) ? 'num' : '' ?>"><?= e($v) ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    <?php if ($rows === []): ?><tr><td colspan="<?= count($headers) ?>">ไม่มีข้อมูล</td></tr><?php endif; ?>
    </tbody>
</table>
