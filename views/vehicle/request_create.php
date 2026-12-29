<?php
/** @var array $vehicles @var array $fuelSources @var array $old @var array $errors @var string $pageTitle */
$pick = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $default);
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
$invalid = static fn (string $key): string => isset($errors[$key]) ? 'is-invalid' : '';
$today = date('Y-m-d');
$period = $pick('period', $old === [] ? 'full' : 'custom');
$fuelPick = $pick('fuel_source', 'none');
?>
<form method="post" action="<?= e(url('/vehicles/requests')) ?>" enctype="multipart/form-data" class="row g-4" data-period-form novalidate>
    <?= csrf_field() ?>

    <div class="col-lg-8">
        <div class="panel mb-4">
            <div class="panel-head">
                <div>
                    <h3 class="panel-title">ขออนุญาตใช้รถราชการ</h3>
                    <p class="panel-sub">กรอกรายละเอียดการเดินทางให้ครบถ้วน เจ้าหน้าที่จะตรวจสอบความว่างของพาหนะให้อัตโนมัติ</p>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label fw-medium" for="vehicle_id">ขออนุญาตใช้รถ</label>
                    <select id="vehicle_id" name="vehicle_id" class="form-select <?= $invalid('vehicle_id') ?>" required>
                        <option value="">เลือกยานพาหนะ</option>
                        <?php foreach ($vehicles as $v): ?>
                            <option value="<?= (int) $v['id'] ?>" data-seats="<?= (int) $v['seats'] ?>" <?= $pick('vehicle_id') === (string) $v['id'] ? 'selected' : '' ?>>
                                <?= e($v['name']) ?> · <?= e($v['plate']) ?> (<?= e($v['type_name']) ?>, <?= (int) $v['seats'] ?> ที่นั่ง)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('vehicle_id') ?>
                </div>

                <div class="col-12">
                    <label class="form-label fw-medium" for="destination">สถานที่ไปราชการ</label>
                    <input id="destination" name="destination" maxlength="255" class="form-control <?= $invalid('destination') ?>"
                           value="<?= e($pick('destination')) ?>" placeholder="เช่น โรงเรียนสารคามพิทยาคม" required>
                    <?= $err('destination') ?>
                </div>

                <div class="col-12">
                    <label class="form-label fw-medium" for="purpose">เพื่อวัตถุประสงค์</label>
                    <input id="purpose" name="purpose" maxlength="255" class="form-control <?= $invalid('purpose') ?>"
                           value="<?= e($pick('purpose')) ?>" placeholder="เช่น นิเทศติดตามการจัดการเรียนการสอน" required>
                    <?= $err('purpose') ?>
                </div>

                <?php require __DIR__ . '/../partials/_period.php'; ?>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="start_date"><span data-period-half hidden>วันที่ใช้รถ</span><span data-period-range>ตั้งแต่วันที่</span></label>
                    <input id="start_date" type="date" name="start_date" min="<?= e($today) ?>" class="form-control <?= $invalid('start_date') ?>"
                           value="<?= e($pick('start_date')) ?>" required>
                    <?= $err('start_date') ?>
                </div>
                <div class="col-md-6" data-period-range>
                    <label class="form-label fw-medium" for="end_date">ถึงวันที่</label>
                    <input id="end_date" type="date" name="end_date" min="<?= e($today) ?>" class="form-control <?= $invalid('end_date') ?>"
                           value="<?= e($pick('end_date')) ?>" required>
                    <?= $err('end_date') ?>
                </div>
                <div class="col-md-6" data-period-custom>
                    <label class="form-label fw-medium" for="start_time">ตั้งแต่เวลา</label>
                    <input id="start_time" type="time" name="start_time" step="1800" class="form-control <?= $invalid('start_time') ?>"
                           value="<?= e($pick('start_time', '08:30')) ?>" required>
                    <?= $err('start_time') ?>
                </div>
                <div class="col-md-6" data-period-custom>
                    <label class="form-label fw-medium" for="end_time">ถึงเวลา</label>
                    <input id="end_time" type="time" name="end_time" step="1800" class="form-control <?= $invalid('end_time') ?>"
                           value="<?= e($pick('end_time', '16:30')) ?>" required>
                    <?= $err('end_time') ?>
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-medium" for="passengers">มีผู้โดยสารทั้งหมด</label>
                    <div class="input-group">
                        <input id="passengers" type="number" name="passengers" min="0" max="100" class="form-control <?= $invalid('passengers') ?>"
                               value="<?= e($pick('passengers', '0')) ?>">
                        <span class="input-group-text">คน</span>
                    </div>
                    <?= $err('passengers') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="controller_name">ผู้ควบคุมรถคือ</label>
                    <input id="controller_name" name="controller_name" maxlength="150" class="form-control <?= $invalid('controller_name') ?>"
                           value="<?= e($pick('controller_name')) ?>" required>
                    <?= $err('controller_name') ?>
                </div>
            </div>
        </div>

        <div class="panel">
            <h3 class="panel-title mb-3">เชื้อเพลิง</h3>
            <div class="service-grid mb-3">
                <?php foreach ($fuelSources as $key => $label): ?>
                    <label class="service-chip">
                        <input type="radio" name="fuel_source" value="<?= e($key) ?>" <?= $fuelPick === $key ? 'checked' : '' ?>>
                        <span><?= e($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="row g-3">
                <div class="col-md-7">
                    <label class="form-label fw-medium" for="fuel_activity">กิจกรรม (กรณีใช้งบโครงการ)</label>
                    <input id="fuel_activity" name="fuel_activity" maxlength="255" class="form-control <?= $invalid('fuel_activity') ?>"
                           value="<?= e($pick('fuel_activity')) ?>">
                    <?= $err('fuel_activity') ?>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-medium" for="fuel_amount">จำนวนเงิน</label>
                    <div class="input-group">
                        <input id="fuel_amount" name="fuel_amount" inputmode="decimal" class="form-control <?= $invalid('fuel_amount') ?>"
                               value="<?= e($pick('fuel_amount')) ?>" placeholder="0.00">
                        <span class="input-group-text">บาท</span>
                    </div>
                    <?= $err('fuel_amount') ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="panel mb-3">
            <h3 class="panel-title mb-3">กรณีพิเศษ</h3>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="self_drive" id="self_drive" <?= isset($old['self_drive']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="self_drive">ขออนุญาตเป็นผู้ขับรถคันดังกล่าวด้วยตนเอง (กรณีไม่มีพนักงานขับรถ) ซึ่งได้รับใบอนุญาตขับรถจากราชการประเภทนี้</label>
            </div>
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="private_car" id="private_car" <?= isset($old['private_car']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="private_car">กรณีรถราชการไม่ว่าง ขออนุญาตใช้รถส่วนตัว</label>
            </div>
            <div class="ps-4">
                <input name="private_plate" maxlength="30" class="form-control form-control-sm mb-2 <?= $invalid('private_plate') ?>"
                       value="<?= e($pick('private_plate')) ?>" placeholder="หมายเลขทะเบียนรถส่วนตัว">
                <?= $err('private_plate') ?>
                <input name="private_driver" maxlength="150" class="form-control form-control-sm mt-2 <?= $invalid('private_driver') ?>"
                       value="<?= e($pick('private_driver')) ?>" placeholder="ชื่อผู้ขับรถ">
                <?= $err('private_driver') ?>
            </div>
        </div>

        <div class="panel mb-3">
            <label class="form-label fw-medium" for="attachment">เอกสารแนบ เช่น ใบอนุญาตขับรถ (ถ้ามี)</label>
            <input id="attachment" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png" class="form-control <?= $invalid('attachment') ?>">
            <div class="form-text">PDF, JPG, PNG ไม่เกิน <?= (int) config('documents.max_mb') ?> MB</div>
            <?= $err('attachment') ?>
        </div>

        <div class="panel">
            <p class="small text-secondary mb-3">
                <i class="fa-solid fa-circle-info me-1"></i>
                คำขอจะผ่านการตรวจสอบโดยเจ้าหน้าที่ ผู้ให้ความเห็นชอบ และผู้อนุมัติตามลำดับ
            </p>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">ส่งคำขอใช้ยานพาหนะ</button>
            <a href="<?= e(url('/vehicles/requests')) ?>" class="btn btn-outline-secondary w-100 mt-2">ยกเลิก</a>
        </div>
    </div>
</form>
