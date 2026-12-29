<?php
/** @var ?int $id @var array $values @var array $errors @var App\Models\User $user @var array $people @var int $year @var array $taken
 *  @var array $balance @var ?array $lastSick @var ?array $assignment @var ?array $school @var array $delegates */
use App\Models\LeaveRequest;
$pick = static fn (string $key, string $default = ''): string => is_scalar($values[$key] ?? null) ? (string) $values[$key] : $default;
$err = static fn (string $key): string => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . e($errors[$key]) . '</div>' : '';
$invalid = static fn (string $key): string => isset($errors[$key]) ? 'is-invalid' : '';
$type = $pick('leave_type', 'sick');
$skipChecked = isset($values['skip_reviewer']);
$approverOverride = $pick('approver_id');
?>
<form method="post" action="<?= e(url($id === null ? '/leave/requests' : '/leave/requests/' . $id)) ?>" enctype="multipart/form-data" class="row g-4" novalidate
      data-leave-form data-days-url="<?= e(url('/leave/requests/days')) ?>">
    <?= csrf_field() ?>
    <div class="col-lg-7">
        <div class="panel mb-4">
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label fw-medium" for="written_at">เขียนที่</label>
                    <input id="written_at" name="written_at" maxlength="150" class="form-control <?= $invalid('written_at') ?>" value="<?= e($pick('written_at', (string) config('app.office'))) ?>">
                    <?= $err('written_at') ?>
                </div>
                <div class="col-12">
                    <span class="form-label fw-medium d-block mb-2">เรื่อง</span>
                    <div class="leave-types">
                        <?php foreach (LeaveRequest::TYPES as $key => $label): ?>
                            <label class="service-chip"><input type="radio" name="leave_type" value="<?= e($key) ?>" <?= $type === $key ? 'checked' : '' ?>> <i class="fa-solid <?= ['sick' => 'fa-stethoscope', 'personal' => 'fa-briefcase', 'maternity' => 'fa-baby', 'vacation' => 'fa-umbrella-beach'][$key] ?? 'fa-file' ?>"></i> <span><?= e($label) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                    <?= $err('leave_type') ?>
                </div>
                <div class="col-12 small">
                    <div>เรียน <?= e(config('app.addressee')) ?></div>
                    <div>ข้าพเจ้า <?= e($user->fullName) ?><?= $user->position !== '' ? ' ตำแหน่ง ' . e($user->position) : '' ?> · <?= e($user->department) ?></div>
                </div>
                <div class="col-12">
                    <label class="form-label fw-medium" for="reason">เนื่องจาก <span class="text-secondary fw-normal" data-show-for="sick">(ไม่บังคับ)</span></label>
                    <textarea id="reason" name="reason" rows="2" maxlength="500" class="form-control <?= $invalid('reason') ?>"><?= e($pick('reason')) ?></textarea>
                    <?= $err('reason') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="start_date">ลาตั้งแต่วันที่</label>
                    <input id="start_date" type="date" name="start_date" class="form-control <?= $invalid('start_date') ?>" value="<?= e($pick('start_date')) ?>" required>
                    <?= $err('start_date') ?>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-medium" for="end_date">ถึงวันที่</label>
                    <input id="end_date" type="date" name="end_date" class="form-control <?= $invalid('end_date') ?>" value="<?= e($pick('end_date')) ?>" required>
                    <?= $err('end_date') ?>
                </div>
                <div class="col-12"><div class="day-count">มีกำหนด <strong data-days>-</strong> วันทำการ <span class="small text-secondary">(ไม่นับเสาร์ อาทิตย์ และวันหยุดราชการ)</span></div></div>

                <div class="col-12" data-show-for="sick">
                    <span class="form-label fw-medium d-block mb-1">ลาครั้งสุดท้าย</span>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small" for="last_leave_start">ตั้งแต่วันที่</label>
                            <input id="last_leave_start" type="date" name="last_leave_start" class="form-control <?= $invalid('last_leave_start') ?>" value="<?= e($pick('last_leave_start', (string) ($lastSick['start_date'] ?? ''))) ?>">
                            <?= $err('last_leave_start') ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="last_leave_end">ถึงวันที่</label>
                            <input id="last_leave_end" type="date" name="last_leave_end" class="form-control <?= $invalid('last_leave_end') ?>" value="<?= e($pick('last_leave_end', (string) ($lastSick['end_date'] ?? ''))) ?>">
                            <?= $err('last_leave_end') ?>
                        </div>
                    </div>
                </div>

                <div class="col-md-8">
                    <label class="form-label fw-medium" for="address">ระหว่างลาติดต่อได้ที่</label>
                    <input id="address" name="address" maxlength="255" class="form-control <?= $invalid('address') ?>" value="<?= e($pick('address')) ?>">
                    <?= $err('address') ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-medium" for="phone">เบอร์โทรศัพท์</label>
                    <input id="phone" name="phone" type="tel" maxlength="30" class="form-control <?= $invalid('phone') ?>" value="<?= e($pick('phone')) ?>">
                    <?= $err('phone') ?>
                </div>
                <div class="col-12">
                    <label class="form-label fw-medium" for="handover_id">ผู้รับมอบงาน (ถ้ามี)</label>
                    <select id="handover_id" name="handover_id" class="form-select <?= $invalid('handover_id') ?>">
                        <option value="">ไม่ระบุ</option>
                        <?php foreach ($people as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= $pick('handover_id') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['full_name']) ?> (<?= e($p['department']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">ผู้รับมอบต้องยืนยันก่อนเจ้าหน้าที่ส่งต่อคำขอ</div>
                    <?= $err('handover_id') ?>
                </div>
                <div class="col-12">
                    <label class="form-label fw-medium" for="attachment"><?= $id === null ? 'เอกสารแนบ (ถ้ามี)' : 'แนบเอกสารเพิ่ม (ถ้ามี)' ?></label>
                    <input id="attachment" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png" class="form-control <?= $invalid('attachment') ?>">
                    <div class="form-text">PDF, JPG, PNG ไม่เกิน <?= (int) config('documents.max_mb') ?> MB</div>
                    <?= $err('attachment') ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="panel mb-3" data-show-for="vacation">
            <h3 class="panel-title mb-2">สิทธิ์ลาพักผ่อน ปีงบประมาณ <?= (int) $balance['year'] ?></h3>
            <p class="mb-2">มีวันลาพักผ่อนสะสม <?= e(fmt_days($balance['carried'])) ?> วันทำการ และประจำปีอีก <?= e(fmt_days($balance['annual'])) ?> วันทำการ รวมเป็น <?= e(fmt_days($balance['total'])) ?> วันทำการ</p>
            <p class="mb-0">ใช้ไปแล้ว <?= e(fmt_days($balance['used'])) ?> · <strong>คงเหลือ <?= e(fmt_days($balance['remaining'])) ?> วันทำการ</strong></p>
        </div>
        <div class="panel mb-3">
            <h3 class="panel-title mb-3">สถิติการลาในปีงบประมาณ <?= (int) $year ?></h3>
            <table class="table table-sm mb-0">
                <thead><tr><th>ประเภท</th><th class="text-end">ลามาแล้ว</th><th class="text-end">ลาครั้งนี้</th><th class="text-end">รวมเป็น</th></tr></thead>
                <tbody>
                <?php foreach (LeaveRequest::TYPES as $key => $label): ?>
                    <tr data-stat="<?= e($key) ?>" data-taken="<?= e($taken[$key]) ?>"><td><?= e($label) ?></td><td class="text-end"><?= e(fmt_days($taken[$key])) ?></td><td class="text-end" data-now>-</td><td class="text-end" data-sum><?= e(fmt_days($taken[$key])) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php require __DIR__ . '/_approvers.php'; ?>
        <div class="panel">
            <button type="submit" class="btn btn-primary w-100 py-2 fw-medium"><?= $id === null ? 'ส่งใบลา' : 'บันทึกการแก้ไข' ?></button>
            <a href="<?= e(url($id === null ? '/leave/requests' : '/leave/requests/' . $id)) ?>" class="btn btn-outline-secondary w-100 mt-2">กลับโดยไม่บันทึก</a>
        </div>
    </div>
</form>
