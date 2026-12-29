<?php
/** @var array $rows @var string[] $types @var bool $schools @var int $year @var array $range @var int[] $years */
use App\Models\LeaveRequest;
$typeQuery = 'type=' . implode(',', $types);
$export = $typeQuery . '&fy=' . $year . ($schools ? '&schools=1' : '');
ob_start(); ?>
<a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/leave/stats.xlsx?' . $export)) ?>"><i class="fa-solid fa-file-excel me-1"></i> Excel</a>
<a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/leave/stats.pdf?' . $export)) ?>"><i class="fa-solid fa-file-pdf me-1"></i> PDF</a>
<?php $headerActions = ob_get_clean();
$yearBase = url(($schools ? '/leave/stats/schools?' : '/leave/stats?') . $typeQuery . '&fy=');
require __DIR__ . '/_year.php'; ?>
<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-table>
            <thead><tr><th>ชื่อ-สกุล</th><th><?= $schools ? 'โรงเรียน' : 'หน่วยงาน' ?></th>
                <?php foreach ($types as $t): ?><th class="text-end"><?= e($t === 'maternity' ? 'คลอดบุตร' : LeaveRequest::TYPES[$t]) ?> (ครั้ง / วัน)</th><?php endforeach; ?>
                <th class="text-end">รวม (วัน)</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $total = 0.0; ?>
                <tr><td class="fw-medium"><?= e($r['full_name']) ?></td><td><?= e($schools ? $r['school_name'] : $r['department']) ?></td>
                    <?php foreach ($types as $t): $total += (float) $r["{$t}_days"]; ?><td class="text-end"><?= (int) $r["{$t}_times"] ?> / <?= e(fmt_days($r["{$t}_days"])) ?></td><?php endforeach; ?>
                    <td class="text-end fw-medium"><?= e(fmt_days($total)) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<p class="small text-secondary mt-3">นับเฉพาะการลาที่อนุมัติแล้ว หักวันที่ยกเลิก ช่วง <?= e(thai_date($range['start'], true)) ?> ถึง <?= e(thai_date($range['end'], true)) ?> การลาข้ามปีงบประมาณนับในปีที่เริ่มลา</p>
