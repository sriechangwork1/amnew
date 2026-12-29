<?php
/** @var array $rooms @var array $services @var array $old @var array $errors @var string $date @var string $pageTitle */
$times = [];
for ($t = 8 * 60; $t <= 17 * 60; $t += 30) {
    $times[] = sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
}
$pick = static fn (string $key, string $default): string => (string) ($old[$key] ?? $default);
$period = $pick('period', $old === [] ? 'morning' : 'custom');
$selectedServices = (array) ($old['services'] ?? []);
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
?>
<form method="post" action="<?= e(url('/bookings')) ?>" class="row g-4" data-period-form novalidate>
    <?= csrf_field() ?>

    <div class="col-lg-8">
        <div class="panel">
            <h3 class="panel-title mb-3">ข้อมูลการขอใช้ห้อง</h3>

            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label fw-medium" for="room_id">ห้องประชุม</label>
                    <select id="room_id" name="room_id" class="form-select <?= isset($errors['room_id']) ? 'is-invalid' : '' ?>" required>
                        <option value="">เลือกห้องประชุม</option>
                        <?php foreach ($rooms as $room): ?>
                            <option value="<?= (int) $room['id'] ?>" <?= $pick('room_id', '') === (string) $room['id'] ? 'selected' : '' ?>>
                                <?= e($room['name']) ?> (รองรับ <?= (int) $room['capacity'] ?> คน)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('room_id') ?>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-medium" for="date">วันที่ใช้ห้อง</label>
                    <input id="date" type="date" name="date" class="form-control <?= isset($errors['date']) ? 'is-invalid' : '' ?>"
                           value="<?= e($pick('date', $date)) ?>" min="<?= e(date('Y-m-d')) ?>" required>
                    <?= $err('date') ?>
                </div>
                <?php require __DIR__ . '/../partials/_period.php'; ?>
                <div class="col-md-4" data-period-custom>
                    <label class="form-label fw-medium" for="start">ตั้งแต่เวลา</label>
                    <select id="start" name="start" class="form-select" required>
                        <?php foreach (array_slice($times, 0, -1) as $t): ?>
                            <option value="<?= e($t) ?>" <?= $pick('start', '09:00') === $t ? 'selected' : '' ?>><?= e($t) ?> น.</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4" data-period-custom>
                    <label class="form-label fw-medium" for="end">ถึงเวลา</label>
                    <select id="end" name="end" class="form-select <?= isset($errors['end']) ? 'is-invalid' : '' ?>" required>
                        <?php foreach (array_slice($times, 1) as $t): ?>
                            <option value="<?= e($t) ?>" <?= $pick('end', '12:00') === $t ? 'selected' : '' ?>><?= e($t) ?> น.</option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('end') ?>
                </div>

                <div class="col-12">
                    <label class="form-label fw-medium" for="purpose">วัตถุประสงค์การใช้ห้อง</label>
                    <input id="purpose" name="purpose" class="form-control <?= isset($errors['purpose']) ? 'is-invalid' : '' ?>"
                           value="<?= e($pick('purpose', '')) ?>" maxlength="255" placeholder="เช่น ประชุมติดตามผลการดำเนินงานประจำเดือน" required>
                    <?= $err('purpose') ?>
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-medium" for="attendees">จำนวนผู้เข้าประชุม</label>
                    <div class="input-group">
                        <input id="attendees" type="number" name="attendees" min="1" max="500"
                               class="form-control <?= isset($errors['attendees']) ? 'is-invalid' : '' ?>"
                               value="<?= e($pick('attendees', '')) ?>" required>
                        <span class="input-group-text">คน</span>
                    </div>
                    <?= $err('attendees') ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="panel mb-3">
            <h3 class="panel-title mb-3">บริการและอุปกรณ์เสริม</h3>
            <div class="service-grid">
                <?php foreach ($services as $svc): ?>
                    <label class="service-chip">
                        <input type="checkbox" name="services[]" value="<?= e($svc) ?>"
                               <?= in_array($svc, $selectedServices, true) ? 'checked' : '' ?>>
                        <span><?= e($svc) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="panel">
            <p class="small text-secondary mb-3">
                <i class="fa-solid fa-circle-info me-1"></i>
                ระบบจะตรวจสอบความซ้ำซ้อนของเวลาให้อัตโนมัติ คำขอจะอยู่ในสถานะ “รออนุมัติ” จนกว่าเจ้าหน้าที่จะพิจารณา
            </p>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">ส่งคำขอจองห้อง</button>
            <a href="<?= e(url('/bookings')) ?>" class="btn btn-outline-secondary w-100 mt-2">ยกเลิก</a>
        </div>
    </div>
</form>
