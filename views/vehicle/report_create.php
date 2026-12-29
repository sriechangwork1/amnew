<?php
/** @var array $requests @var ?array $selected @var ?int $lastOdometer @var array $old @var array $errors @var string $pageTitle */
$pick = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $default);
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
$invalid = static fn (string $key): string => isset($errors[$key]) ? 'is-invalid' : '';
$selectedId = $selected['id'] ?? $pick('request_id');
?>
<div class="row justify-content-center">
<div class="col-lg-8">
<?php if ($requests === []): ?>
    <div class="panel empty-state">
        <i class="fa-regular fa-file-lines"></i>
        <p>ไม่มีคำขอที่อนุมัติแล้วซึ่งยังไม่มีรายงาน</p>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/vehicles/requests')) ?>">ดูคำขอทั้งหมด</a>
    </div>
<?php else: ?>
<form method="post" action="<?= e(url('/vehicles/reports')) ?>" enctype="multipart/form-data" class="panel" novalidate>
    <?= csrf_field() ?>
    <div class="panel-head">
        <div>
            <h3 class="panel-title">รายงานการใช้ยานพาหนะ</h3>
            <p class="panel-sub">บันทึกเลขไมล์และน้ำมันหลังกลับจากการเดินทาง</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12">
            <label class="form-label fw-medium" for="request_id">คำขอใช้ยานพาหนะ</label>
            <select id="request_id" name="request_id" class="form-select <?= $invalid('request_id') ?>" required
                    data-nav="<?= e(url('/vehicles/reports/create?request_id=')) ?>">
                <?php foreach ($requests as $r): ?>
                    <option value="<?= (int) $r['id'] ?>" <?= (string) $selectedId === (string) $r['id'] ? 'selected' : '' ?>>
                        <?= e(request_no((int) $r['id'])) ?> · <?= e($r['vehicle_name']) ?> · <?= e($r['destination']) ?> · <?= e(thai_date(substr($r['start_at'], 0, 10))) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $err('request_id') ?>
        </div>

        <?php if ($selected !== null): ?>
        <div class="col-md-6">
            <label class="form-label fw-medium">ผู้ขับรถ</label>
            <input class="form-control" value="<?= e($selected['driver_name'] ?? ($selected['self_drive'] ? 'ผู้ขอขับรถด้วยตนเอง' : ($selected['private_car'] ? $selected['private_driver'] : '-'))) ?>" disabled>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-medium" for="report_date">วันที่รายงาน</label>
            <input id="report_date" type="date" name="report_date" max="<?= e(date('Y-m-d')) ?>"
                   class="form-control <?= $invalid('report_date') ?>" value="<?= e($pick('report_date', date('Y-m-d'))) ?>" required>
            <?= $err('report_date') ?>
        </div>

        <div class="col-md-6">
            <label class="form-label fw-medium" for="odometer_start">เลขเข็มไมล์เมื่อเริ่มเดินทาง</label>
            <div class="input-group">
                <input id="odometer_start" type="number" name="odometer_start" min="0" max="9999999"
                       class="form-control <?= $invalid('odometer_start') ?>"
                       value="<?= e($pick('odometer_start', $lastOdometer !== null ? (string) $lastOdometer : '')) ?>" required>
                <span class="input-group-text">กม.</span>
            </div>
            <?= $err('odometer_start') ?>
            <?php if ($lastOdometer !== null): ?>
                <div class="form-text">บันทึกล่าสุดของรถคันนี้ <?= number_format($lastOdometer) ?> กม.</div>
            <?php endif; ?>
        </div>
        <div class="col-md-6">
            <label class="form-label fw-medium" for="odometer_end">เลขเข็มไมล์เมื่อสิ้นสุด</label>
            <div class="input-group">
                <input id="odometer_end" type="number" name="odometer_end" min="0" max="9999999"
                       class="form-control <?= $invalid('odometer_end') ?>" value="<?= e($pick('odometer_end')) ?>" required>
                <span class="input-group-text">กม.</span>
            </div>
            <?= $err('odometer_end') ?>
        </div>

        <div class="col-md-6">
            <label class="form-label fw-medium" for="fuel_remaining">น้ำมันเชื้อเพลิงคงเหลือ</label>
            <div class="input-group">
                <input id="fuel_remaining" name="fuel_remaining" inputmode="decimal" class="form-control <?= $invalid('fuel_remaining') ?>"
                       value="<?= e($pick('fuel_remaining')) ?>" placeholder="0.00" required>
                <span class="input-group-text">ลิตร</span>
            </div>
            <?= $err('fuel_remaining') ?>
        </div>
        <div class="col-12 row g-3 m-0 p-0">
            <?php foreach (['photo_start' => 'รูปเลขไมล์เมื่อเริ่มเดินทาง (ถ้ามี)', 'photo_end' => 'รูปเลขไมล์เมื่อสิ้นสุด (ถ้ามี)'] as $field => $label): ?>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="<?= $field ?>"><?= e($label) ?></label>
                    <input id="<?= $field ?>" type="file" name="<?= $field ?>" accept="image/jpeg,image/png" class="form-control <?= $invalid($field) ?>">
                    <?= $err($field) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="col-12">
            <label class="form-label fw-medium" for="remark">สภาพการณ์ / หมายเหตุ</label>
            <textarea id="remark" name="remark" rows="2" maxlength="500" class="form-control <?= $invalid('remark') ?>"><?= e($pick('remark')) ?></textarea>
            <?= $err('remark') ?>
        </div>
        <div class="col-12 d-flex gap-2">
            <button type="submit" class="btn btn-primary px-4">บันทึกรายงาน</button>
            <a href="<?= e(url('/vehicles/reports')) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
        </div>
        <?php endif; ?>
    </div>
</form>
<?php endif; ?>
</div>
</div>
