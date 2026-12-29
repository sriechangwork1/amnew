<?php
/** @var array $months @var string $today @var ?array $assignment @var array $delegates @var array $old @var array $errors @var string $pageTitle */
$pick = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $default);
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
$invalid = static fn (string $key): string => isset($errors[$key]) ? 'is-invalid' : '';
$chosen = array_map('strval', (array) ($old['dates'] ?? []));
$weekdays = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];
$approverOverride = $pick('approver_id');
?>
<form method="post" action="<?= e(url('/travel/requests')) ?>" enctype="multipart/form-data" class="row g-4" novalidate>
    <?= csrf_field() ?>

    <div class="col-lg-7">
        <div class="panel mb-4">
            <div class="panel-head">
                <div>
                    <h3 class="panel-title">ขออนุญาตไปราชการ</h3>
                    <p class="panel-sub">เลือกวันไปราชการจากปฏิทิน เลือกได้หลายวันที่ไม่ต่อเนื่องกัน</p>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label fw-medium" for="subject">(เรื่อง) ไปราชการ</label>
                    <input id="subject" name="subject" maxlength="255" class="form-control <?= $invalid('subject') ?>"
                           value="<?= e($pick('subject')) ?>" placeholder="เช่น ประชุมเชิงปฏิบัติการสรุปผลดำเนินงาน" required>
                    <?= $err('subject') ?>
                </div>
                <div class="col-12">
                    <label class="form-label fw-medium" for="destination">สถานที่ไปราชการ</label>
                    <input id="destination" name="destination" maxlength="255" class="form-control <?= $invalid('destination') ?>"
                           value="<?= e($pick('destination')) ?>" required>
                    <?= $err('destination') ?>
                </div>
                <div class="col-12">
                    <label class="form-label fw-medium">วันไปราชการ</label>
                    <div class="row g-3">
                        <?php foreach ($months as $month): ?>
                            <div class="col-md-6">
                                <table class="table table-bordered calendar-table mb-0">
                                    <thead>
                                        <tr><th colspan="7" class="text-center"><?= e($month['title']) ?></th></tr>
                                        <tr><?php foreach ($weekdays as $wd): ?><th class="text-center small"><?= e($wd) ?></th><?php endforeach; ?></tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($month['weeks'] as $week): ?>
                                        <tr>
                                            <?php foreach ($week as $cell): ?>
                                                <?php if ($cell === null): ?>
                                                    <td></td>
                                                <?php else:
                                                    $past = $cell < $today;
                                                    $checked = in_array($cell, $chosen, true);
                                                ?>
                                                    <td class="text-center p-1 <?= $checked ? 'is-chosen' : '' ?>">
                                                        <label class="d-block mb-0 <?= $past ? 'text-muted' : '' ?>">
                                                            <input type="checkbox" class="form-check-input me-1" name="dates[]" value="<?= e($cell) ?>"
                                                                   <?= $checked ? 'checked' : '' ?> <?= $past ? 'disabled' : '' ?>>
                                                            <?= (int) substr($cell, 8, 2) ?>
                                                        </label>
                                                    </td>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?= $err('dates') ?>
                </div>
                <div class="col-12">
                    <label class="form-label fw-medium" for="vehicle">พาหนะ</label>
                    <input id="vehicle" name="vehicle" maxlength="255" class="form-control <?= $invalid('vehicle') ?>"
                           value="<?= e($pick('vehicle')) ?>" placeholder="เช่น รถยนต์ส่วนบุคคล ทะเบียน กข 1234 มหาสารคาม">
                    <?= $err('vehicle') ?>
                </div>
                <div class="col-12">
                    <label class="form-label fw-medium" for="attachment">เอกสาร (ถ้ามี)</label>
                    <input id="attachment" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                           class="form-control <?= $invalid('attachment') ?>">
                    <div class="form-text">รองรับ PDF, JPG, PNG ขนาดไม่เกิน 5 MB</div>
                    <?= $err('attachment') ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="panel mb-3">
            <h3 class="panel-title mb-3">ผู้พิจารณาของคุณ</h3>
            <?php if ($assignment === null || ($assignment['reviewer_id'] === null && $assignment['approver_id'] === null)): ?>
                <div class="alert alert-warning small mb-0">ยังไม่ได้กำหนดผู้บังคับบัญชาของคุณ กรุณาติดต่อเจ้าหน้าที่</div>
            <?php else: ?>
                <dl class="detail-grid mb-0">
                    <dt>ผู้บังคับบัญชาขั้นต้น</dt><dd><?= e($assignment['reviewer_name'] ?? '-') ?></dd>
                    <dt>ผู้อนุมัติ</dt><dd><?= e($assignment['approver_name'] ?? '-') ?></dd>
                </dl>
            <?php endif; ?>
        </div>

        <div class="panel mb-3">
            <h3 class="panel-title mb-3">ตัวเลือกเพิ่มเติม</h3>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="skip_reviewer" id="skip_reviewer" <?= isset($old['skip_reviewer']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="skip_reviewer">
                    ไม่ต้องผ่านผู้บังคับบัญชาขั้นต้น
                    <span class="d-block small text-secondary">เลือกกรณีผู้บังคับบัญชาขั้นต้นไม่ได้ปฏิบัติราชการ</span>
                </label>
            </div>
            <label class="form-label fw-medium" for="approver_id">เลือกผู้อนุมัติ (ปกติไม่ต้องเลือก)</label>
            <select id="approver_id" name="approver_id" class="form-select <?= $invalid('approver_id') ?>">
                <option value="">ใช้ผู้อนุมัติตามที่กำหนดไว้</option>
                <?php foreach ($delegates as $d): ?>
                    <option value="<?= (int) $d['id'] ?>" <?= $approverOverride === (string) $d['id'] ? 'selected' : '' ?>>
                        <?= e($d['full_name']) ?> (<?= e($d['department']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="form-text">ใช้กรณีผู้อนุมัติปกติไม่อยู่ เช่น รองผู้อำนวยการ ซึ่งเป็นผู้ปฏิบัติราชการแทน</div>
            <?= $err('approver_id') ?>
        </div>

        <div class="panel">
            <p class="small text-secondary mb-3">
                <i class="fa-solid fa-circle-info me-1"></i>
                คำขอจะผ่านเจ้าหน้าที่ ผู้บังคับบัญชาขั้นต้น และผู้อนุมัติตามลำดับ
            </p>
            <button type="submit" class="btn btn-primary w-100 py-2 fw-medium">ส่งคำขอ</button>
            <a href="<?= e(url('/travel/requests')) ?>" class="btn btn-outline-secondary w-100 mt-2">ยกเลิก</a>
        </div>
    </div>
</form>
