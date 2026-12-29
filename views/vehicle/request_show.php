<?php
/** @var array $req @var array $logs @var ?array $report @var array $drivers @var ?array $stage @var bool $canAct
 *  @var bool $needsDriver @var bool $isOwner @var bool $isStaff @var string $pageTitle */
use App\Models\VehiclePermission;

$order = ['pending' => 0, 'officer_checked' => 1, 'reviewed' => 2, 'approved' => 3];
$current = $order[$req['status']] ?? null;
$steps = [
    ['role' => 'checker',  'label' => 'เจ้าหน้าที่ตรวจสอบ',   'by' => $req['checker_name'],  'icon' => 'fa-user-check'],
    ['role' => 'reviewer', 'label' => 'ผู้ให้ความเห็นชอบ',    'by' => $req['reviewer_name'], 'icon' => 'fa-comments'],
    ['role' => 'approver', 'label' => 'ผู้อนุมัติ',            'by' => $req['approver_name'], 'icon' => 'fa-stamp'],
];
$duration = App\Models\VehicleRequest::duration($req['start_at'], $req['end_at']);
$fuelLabels = ['none' => 'ไม่ขอใช้งบเชื้อเพลิงกลาง สพท.', 'central' => 'งบเชื้อเพลิงกลางของ สพท.', 'project' => 'งบเชื้อเพลิงจากโครงการ'];
$isFinal = in_array($req['status'], ['approved', 'rejected', 'cancelled'], true);
?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <a href="<?= e(url('/vehicles/requests')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i> กลับ</a>
    <span class="fw-semibold"><?= e(request_no((int) $req['id'])) ?></span>
    <span class="status-pill status-<?= e($req['status']) ?>"><?= e(status_label($req['status'])) ?></span>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="panel mb-4">
            <h3 class="panel-title mb-3">รายละเอียดการใช้รถราชการ</h3>
            <dl class="detail-grid">
                <dt>ผู้ขอ</dt><dd><?= e($req['requester_name']) ?> · <?= e($req['requester_dept']) ?></dd>
                <dt>ยานพาหนะ</dt><dd><?= e($req['vehicle_name']) ?> (<?= e($req['vehicle_plate']) ?>) · <?= e($req['type_name']) ?></dd>
                <dt>สถานที่ไปราชการ</dt><dd><?= e($req['destination']) ?></dd>
                <dt>วัตถุประสงค์</dt><dd><?= e($req['purpose']) ?></dd>
                <dt>ตั้งแต่</dt><dd><?= e(fmt_datetime($req['start_at'])) ?></dd>
                <dt>ถึง</dt><dd><?= e(fmt_datetime($req['end_at'])) ?></dd>
                <dt>รวม</dt><dd><?= e($duration) ?></dd>
                <dt>ผู้โดยสาร</dt><dd><?= (int) $req['passengers'] ?> คน</dd>
                <dt>ผู้ควบคุมรถ</dt><dd><?= e($req['controller_name']) ?></dd>
                <dt>เชื้อเพลิง</dt>
                <dd>
                    <?= e($fuelLabels[$req['fuel_source']] ?? '-') ?>
                    <?php if ($req['fuel_source'] === 'project'): ?>
                        <div class="small text-secondary">กิจกรรม: <?= e($req['fuel_activity']) ?> · <?= number_format((float) $req['fuel_amount'], 2) ?> บาท</div>
                    <?php endif; ?>
                </dd>
                <dt>พนักงานขับรถ</dt>
                <dd>
                    <?php if ($req['self_drive']): ?>
                        ผู้ขอขับรถด้วยตนเอง
                    <?php elseif ($req['private_car']): ?>
                        รถส่วนตัว <?= e($req['private_plate']) ?> · ผู้ขับ <?= e($req['private_driver']) ?>
                    <?php else: ?>
                        <?= e($req['driver_name'] ?? 'ยังไม่ได้กำหนด') ?>
                    <?php endif; ?>
                </dd>
            </dl>
        </section>

        <section class="panel mb-4">
            <h3 class="panel-title mb-3">เอกสาร</h3>
            <?php require dirname(__DIR__) . '/documents/_list.php'; ?>
        </section>

        <?php if ($canAct): ?>
        <section class="panel mb-4 decision-panel">
            <h3 class="panel-title mb-1"><?= e($stage ? VehiclePermission::ROLE_LABELS[$stage['role']] : '') ?>: ขั้นตอนของคุณ</h3>
            <p class="panel-sub mb-3">
                <?= $needsDriver ? 'เลือกพนักงานขับรถ แล้วส่งต่อให้ขั้นตอนถัดไป' : 'ตรวจสอบรายละเอียดแล้วส่งต่อหรือไม่อนุมัติ' ?>
            </p>
            <form method="post" action="<?= e(url('/vehicles/requests/' . $req['id'] . '/decide')) ?>" id="vehicle-decide">
                <?= csrf_field() ?>
                <input type="hidden" name="decision" value="">
                <?php if ($needsDriver): ?>
                    <div class="mb-3">
                        <label class="form-label fw-medium" for="driver_id">เห็นควรให้เป็นพนักงานขับรถในราชการนี้</label>
                        <select id="driver_id" name="driver_id" class="form-select">
                            <option value="">เลือกพนักงานขับรถ</option>
                            <?php foreach ($drivers as $d): ?>
                                <option value="<?= (int) $d['id'] ?>" <?= (int) ($req['driver_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>>
                                    <?= e($d['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label fw-medium" for="remark">ความเห็น / เหตุผล (จำเป็นเมื่อไม่อนุมัติ)</label>
                    <textarea id="remark" name="remark" rows="2" maxlength="500" class="form-control"></textarea>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-outline-danger" data-set-decision="reject"><i class="fa-solid fa-ban me-1"></i> ไม่อนุมัติ</button>
                    <button type="button" class="btn btn-success" data-set-decision="approve">
                        <i class="fa-solid fa-circle-check me-1"></i> <?= $stage['role'] === 'approver' ? 'อนุมัติ' : 'เห็นชอบและส่งต่อ' ?>
                    </button>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <?php if ($req['status'] === 'rejected'): ?>
            <div class="alert alert-danger">
                <strong>ไม่อนุมัติ</strong><?= $req['remark'] ? ' · เหตุผล: ' . e($req['remark']) : '' ?>
            </div>
        <?php endif; ?>

        <?php if ($isOwner && $req['status'] === 'pending'): ?>
            <form method="post" action="<?= e(url('/vehicles/requests/' . $req['id'] . '/cancel')) ?>" data-confirm="ยืนยันยกเลิกคำขอนี้หรือไม่?">
                <?= csrf_field() ?>
                <button class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-xmark me-1"></i> ยกเลิกคำขอ</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="col-lg-5">
        <section class="panel mb-4">
            <h3 class="panel-title mb-3">ลำดับการพิจารณา</h3>
            <ol class="stage-track">
                <?php foreach ($steps as $i => $step):
                    $state = $current === null ? 'idle' : ($current > $i ? 'done' : ($current === $i ? 'current' : 'idle'));
                ?>
                    <li class="stage-step is-<?= e($state) ?>">
                        <span class="stage-dot"><i class="fa-solid <?= e($step['icon']) ?>"></i></span>
                        <div>
                            <div class="fw-semibold"><?= e($step['label']) ?></div>
                            <div class="small text-secondary"><?= $step['by'] ? e($step['by']) : ($state === 'current' ? 'รอดำเนินการ' : '-') ?></div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php if ($req['status'] === 'approved'): ?>
                <div class="alert alert-success mt-3 mb-0 py-2">อนุมัติแล้ว<?= $req['decided_at'] ? ' เมื่อ ' . e(fmt_datetime($req['decided_at'])) : '' ?></div>
            <?php elseif ($isFinal): ?>
                <div class="small text-secondary mt-3"><?= e(status_label($req['status'])) ?></div>
            <?php endif; ?>
        </section>

        <section class="panel mb-4">
            <div class="panel-head">
                <h3 class="panel-title">รายงานการใช้ยานพาหนะ</h3>
            </div>
            <?php if ($report !== null): ?>
                <dl class="detail-grid">
                    <dt>วันที่รายงาน</dt><dd><?= e(thai_date($report['report_date'])) ?></dd>
                    <dt>ไมล์เริ่มต้น</dt><dd><?= number_format((int) $report['odometer_start']) ?> กม.</dd>
                    <dt>ไมล์สิ้นสุด</dt><dd><?= number_format((int) $report['odometer_end']) ?> กม.</dd>
                    <dt>ระยะทาง</dt><dd><?= number_format((int) $report['odometer_end'] - (int) $report['odometer_start']) ?> กม.</dd>
                    <dt>น้ำมันคงเหลือ</dt><dd><?= e(number_format((float) $report['fuel_remaining'], 2)) ?> ลิตร</dd>
                    <dt>ผู้รายงาน</dt><dd><?= e($report['reporter_name']) ?></dd>
                </dl>
            <?php elseif ($req['status'] === 'approved' && ($isOwner || $isStaff)): ?>
                <p class="small text-secondary">ยังไม่มีรายงาน บันทึกหลังกลับจากการเดินทาง</p>
                <a class="btn btn-primary btn-sm" href="<?= e(url('/vehicles/reports/create?request_id=' . $req['id'])) ?>">
                    <i class="fa-solid fa-pen-to-square me-1"></i> บันทึกรายงานการใช้งาน
                </a>
            <?php else: ?>
                <p class="small text-secondary mb-0">จะบันทึกรายงานได้เมื่อคำขอได้รับอนุมัติ</p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <h3 class="panel-title mb-3">ประวัติการดำเนินการ</h3>
            <ul class="upcoming-list mb-0">
                <?php foreach ($logs as $log): ?>
                    <li class="small mb-2">
                        <span class="text-secondary"><?= e(fmt_datetime((string) $log['created_at'])) ?></span>
                        · <?= e($log['full_name'] ?? 'ระบบ') ?>
                        · <strong><?= e(log_label($log['action'])) ?></strong>
                        <?= $log['note'] ? '<div class="text-secondary">' . e($log['note']) . '</div>' : '' ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</div>
