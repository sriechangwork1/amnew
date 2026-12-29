<?php
/** @var array $reports @var string $pageTitle */
ob_start(); ?>
<?php if ($isStaff): ?>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/export/vehicle-reports.xlsx')) ?>"><i class="fa-solid fa-file-excel me-1"></i> Excel</a>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/export/vehicle-reports.pdf')) ?>"><i class="fa-solid fa-file-pdf me-1"></i> PDF</a>
<?php endif; ?>
<a class="btn btn-primary btn-sm" href="<?= e(url('/vehicles/reports/create')) ?>"><i class="fa-solid fa-plus me-1"></i> บันทึกรายงาน</a>
<?php $headerActions = ob_get_clean(); ?>

<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-table>
            <thead>
                <tr>
                    <th>วันที่รายงาน</th>
                    <th>คำขอ</th>
                    <th>ยานพาหนะ</th>
                    <th>ปลายทาง / ผู้ขับ</th>
                    <th class="text-end">ไมล์ (เริ่ม → สิ้นสุด)</th>
                    <th class="text-end">ระยะทาง</th>
                    <th class="text-end">น้ำมันคงเหลือ</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($reports as $r): ?>
                <tr>
                    <td><?= e(thai_date($r['report_date'])) ?><div class="small text-secondary"><?= e($r['reporter_name']) ?></div></td>
                    <td>
                        <a href="<?= e(url('/vehicles/requests/' . $r['request_id'])) ?>" class="text-decoration-none fw-medium"><?= e(request_no((int) $r['request_id'])) ?></a>
                    </td>
                    <td><?= e($r['vehicle_name']) ?><div class="small text-secondary"><?= e($r['vehicle_plate']) ?></div></td>
                    <td>
                        <?= e($r['destination']) ?>
                        <div class="small text-secondary"><?= e($r['driver_name'] ?? 'ผู้ขับรถด้วยตนเอง/รถส่วนตัว') ?></div>
                    </td>
                    <td class="text-end"><?= number_format((int) $r['odometer_start']) ?> → <?= number_format((int) $r['odometer_end']) ?></td>
                    <td class="text-end fw-medium"><?= number_format((int) $r['odometer_end'] - (int) $r['odometer_start']) ?> กม.</td>
                    <td class="text-end"><?= e(number_format((float) $r['fuel_remaining'], 2)) ?> ล.</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
