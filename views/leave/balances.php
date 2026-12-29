<?php
/** @var array $rows @var int $year @var int[] $years */
$yearBase = url('/leave/balances?fy=');
require __DIR__ . '/_year.php'; ?>
<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-table>
            <thead><tr><th>ชื่อ-สกุล</th><th>หน่วยงาน</th><th class="text-end">สะสม</th><th class="text-end">ประจำปี</th><th class="text-end">รวม</th><th class="text-end">ใช้ไป</th><th class="text-end">คงเหลือ</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="fw-medium"><?= e($r['full_name']) ?></td><td><?= e($r['department']) ?></td>
                    <?php foreach (['carried', 'annual', 'total', 'used', 'remaining'] as $c): ?><td class="text-end"><?= e(fmt_days($r[$c])) ?></td><?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<p class="small text-secondary mt-3">หน่วยเป็นวันทำการ "ใช้ไป" รวมคำขอที่รอพิจารณา และหักวันที่ยกเลิกแล้ว</p>
