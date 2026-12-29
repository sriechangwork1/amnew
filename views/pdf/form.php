<?php
/** Printed request form. @var string $title @var string $no @var string $subject @var string $to @var string $date @var string[] $paragraphs
 *  @var string $signer @var string $signer_position @var array $logs @var string $status */
require __DIR__ . '/_style.php';
?>
<div class="band">&nbsp;</div>
<table width="100%"><tr><td class="sub"><?= e($no) ?></td><td class="sub right">สถานะ: <?= e($status) ?></td></tr></table>
<h1 class="center"><?= e($title) ?></h1>
<p class="right">
    เขียนที่ <?= e(($written_at ?? null) ?: config('app.office')) ?><br>
    วันที่ <?= e(thai_date(substr($date, 0, 10), true)) ?>
</p>
<p>เรื่อง <?= e($subject) ?><br>เรียน <?= e($to) ?></p>
<?php foreach ($paragraphs as $p): ?>
    <p class="para"><?= e($p) ?></p>
<?php endforeach; ?>
<?php if (!empty($rows)): ?>
    <table class="plain" style="margin-left: 2.2cm">
        <?php foreach ($rows as $label => $value): ?><tr><td class="label" width="110"><?= e($label) ?></td><td><?= e($value) ?></td></tr><?php endforeach; ?>
    </table>
<?php endif; ?>
<p class="para">จึงเรียนมาเพื่อโปรดพิจารณา</p>
<table width="100%"><tr><td width="50%"></td><td class="center">
    ลงชื่อ ....................................................<br>(<?= e($signer) ?>)<?= $signer_position !== '' ? '<br>ตำแหน่ง ' . e($signer_position) : '' ?>
</td></tr></table>
<?php if (!empty($stats)): ?>
    <p><span class="heading">สถิติการลาในปีงบประมาณ <?= e($stats_year) ?></span> (วันทำการ)</p>
    <table class="grid">
        <thead><tr><th>ประเภท</th><th class="num">ลามาแล้ว</th><th class="num">ลาครั้งนี้</th><th class="num">รวมเป็น</th></tr></thead>
        <tbody>
        <?php foreach ($stats as $s): ?><tr><td><?= e($s[0]) ?></td><td class="num"><?= e($s[1]) ?></td><td class="num"><?= e($s[2]) ?></td><td class="num"><?= e($s[3]) ?></td></tr><?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
<p class="heading">บันทึกการพิจารณา</p>
<table class="grid">
    <thead><tr><th>วัน-เวลา</th><th>ผู้ดำเนินการ</th><th>รายการ</th><th>ความเห็น / คำสั่ง</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $log): ?>
        <tr><td><?= e(fmt_datetime((string) $log['created_at'])) ?></td><td><?= e($log['full_name'] ?? 'ระบบ') ?></td><td><?= e(log_label($log['action'])) ?></td><td><?= e($log['note'] ?: '-') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
