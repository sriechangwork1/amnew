<?php
/** Approval order. @var string $title @var string $no @var string[] $paragraphs @var array $rows @var ?string $order
 *  @var string $decided_at @var string $approver @var string $approver_position */
require __DIR__ . '/_style.php';
?>
<div class="band">&nbsp;</div>
<p class="center"><b><?= e(config('app.office')) ?></b></p>
<h1 class="center"><?= e($title) ?></h1>
<p class="center">อ้างถึงคำขอเลขที่ <?= e($no) ?></p>
<?php foreach ($paragraphs as $p): ?><p class="para"><?= e($p) ?></p><?php endforeach; ?>
<table class="plain" style="margin-left: 2.2cm">
    <?php foreach ($rows as $label => $value): ?><tr><td class="label" width="110"><?= e($label) ?></td><td><?= e($value) ?></td></tr><?php endforeach; ?>
</table>
<p class="para">คำสั่ง: <?= e($order ?: 'อนุญาต') ?></p>
<p class="para">สั่ง ณ วันที่ <?= e(thai_date(substr($decided_at, 0, 10), true)) ?></p>
<br>
<table width="100%"><tr><td width="45%"></td><td class="center">
    ลงชื่อ ....................................................<br>(<?= e($approver) ?>)<?= $approver_position !== '' ? '<br>ตำแหน่ง ' . e($approver_position) : '' ?>
</td></tr></table>
