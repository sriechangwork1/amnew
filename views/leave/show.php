<?php
/** @var array $req @var ?array $refLeave @var array $cancellations @var array $taken @var int $year @var array $logs @var array $documents
 *  @var ?string $actor @var bool $canAct @var bool $isOwner */
use App\Models\LeaveRequest;
$isLeave = $req['kind'] === 'leave';
$position = ['submitted' => 0, 'checked' => 1, 'reviewed' => 2, 'approved' => 3][$req['status']] ?? null;
$steps = [
    ['label' => 'เจ้าหน้าที่การลา (ตรวจสอบ)', 'by' => $req['checker_name'], 'icon' => 'fa-user-pen', 'skipped' => false],
    ['label' => 'ผู้บังคับบัญชาขั้นต้น (เห็นชอบ)', 'by' => $req['reviewer_name'], 'icon' => 'fa-comments', 'skipped' => (bool) $req['skip_reviewer']],
    ['label' => 'ผู้อนุมัติ (อนุมัติ / คำสั่ง)', 'by' => $req['approver_name'], 'icon' => 'fa-stamp', 'skipped' => false],
];
$commentLabel = ['checker' => 'ความเห็นของเจ้าหน้าที่', 'reviewer' => 'ความเห็นของผู้บังคับบัญชาขั้นต้น', 'approver' => 'คำสั่ง'][$actor ?? ''] ?? '';
$r = $req;
?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <a href="<?= e(url($isOwner ? '/leave/requests' : '/dashboard')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i> กลับ</a>
    <span class="fw-semibold"><?= e(leave_no((int) $req['id'])) ?> · <?= e(LeaveRequest::title($req)) ?></span>
    <?php require __DIR__ . '/_status.php'; ?>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="panel mb-4">
            <h3 class="panel-title mb-3">รายละเอียด</h3>
            <dl class="detail-grid">
                <dt>ผู้ลา</dt><dd><?= e($req['requester_name']) ?><?= $req['requester_position'] !== '' ? ' · ' . e($req['requester_position']) : '' ?> · <?= e($req['requester_dept']) ?></dd>
                <dt>วันที่ยื่น</dt><dd><?= e(fmt_datetime((string) $req['created_at'])) ?></dd>
                <?php if ($refLeave !== null): ?>
                    <dt>อ้างถึงการลา</dt>
                    <dd><a href="<?= e(url('/leave/requests/' . $refLeave['id'])) ?>"><?= e(leave_no((int) $refLeave['id'])) ?></a>
                        <?= e(thai_date($refLeave['start_date'], true)) ?> ถึง <?= e(thai_date($refLeave['end_date'], true)) ?> (<?= e(fmt_days($refLeave['days'])) ?> วันทำการ)</dd>
                <?php endif; ?>
                <dt><?= $isLeave ? 'ลาตั้งแต่วันที่' : 'ยกเลิกตั้งแต่วันที่' ?></dt><dd><?= e(thai_date($req['start_date'], true)) ?></dd>
                <dt>ถึงวันที่</dt><dd><?= e(thai_date($req['end_date'], true)) ?></dd>
                <dt>มีกำหนด</dt><dd><?= e(fmt_days($req['days'])) ?> วันทำการ</dd>
                <dt>เนื่องจาก</dt><dd><?= e($req['reason'] ?: '-') ?></dd>
                <?php if ($req['last_leave_start']): ?><dt>ลาครั้งสุดท้าย</dt><dd><?= e(thai_date($req['last_leave_start'], true)) ?> ถึง <?= e(thai_date($req['last_leave_end'], true)) ?></dd><?php endif; ?>
                <?php if ($isLeave): ?>
                    <dt>ติดต่อระหว่างลา</dt><dd><?= e($req['address'] ?: '-') ?><?= $req['phone'] ? ' · โทร ' . e($req['phone']) : '' ?></dd>
                    <dt>ผู้รับมอบงาน</dt>
                    <dd><?= e($req['handover_name'] ?? '-') ?>
                        <?php if ($req['handover_id'] !== null): ?><span class="status-pill <?= $req['handover_confirmed'] ? 'status-approved' : 'status-pending' ?>"><?= $req['handover_confirmed'] ? 'รับมอบงานแล้ว' : 'รอยืนยัน' ?></span><?php endif; ?></dd>
                <?php endif; ?>
            </dl>
        </section>

        <?php if ($canAct): ?>
        <section class="panel mb-4 decision-panel">
            <h3 class="panel-title mb-1">ขั้นตอนของคุณ</h3>
            <p class="panel-sub mb-3">ระบุความเห็นแล้วเลือกเห็นชอบ หรือไม่อนุมัติ (ต้องระบุเหตุผล)</p>
            <form method="post" action="<?= e(url('/leave/requests/' . $req['id'] . '/decide')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="decision" value="">
                <?php if ($actor === 'checker' && $req['handover_id'] !== null && !$req['handover_confirmed']): ?>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="handover_seen" id="handover_seen">
                        <label class="form-check-label" for="handover_seen">รับมอบงานแล้ว <span class="small text-secondary">(<?= e($req['handover_name']) ?> ยังไม่ได้ยืนยันในระบบ)</span></label>
                    </div>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label fw-medium" for="remark"><?= e($commentLabel) ?></label>
                    <textarea id="remark" name="remark" rows="3" maxlength="1000" class="form-control"></textarea>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-outline-danger" data-set-decision="reject"><i class="fa-solid fa-ban me-1"></i> ไม่อนุมัติ</button>
                    <button type="button" class="btn btn-success" data-set-decision="approve"><i class="fa-solid fa-circle-check me-1"></i> <?= $actor === 'approver' ? 'อนุมัติ' : 'เห็นชอบและส่งต่อ' ?></button>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <?php if ($req['status'] === 'rejected'): ?>
            <div class="alert alert-danger"><strong>ไม่อนุมัติ</strong> · เหตุผล: <?= e($req['remark'] ?: '-') ?></div>
        <?php endif; ?>

        <?php if ($isOwner && $req['status'] === 'submitted'): ?>
            <div class="d-flex gap-2 mb-4">
                <?php if ($isLeave): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/leave/requests/' . $req['id'] . '/edit')) ?>"><i class="fa-solid fa-pen me-1"></i> แก้ไข</a><?php endif; ?>
                <form method="post" action="<?= e(url('/leave/requests/' . $req['id'] . '/withdraw')) ?>" data-confirm="ยืนยันยกเลิกคำขอนี้หรือไม่?">
                    <?= csrf_field() ?>
                    <button class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-xmark me-1"></i> ยกเลิกคำขอ</button>
                </form>
            </div>
        <?php elseif ($isOwner && $isLeave && $req['status'] === 'approved'): ?>
            <a class="btn btn-outline-secondary btn-sm mb-4" href="<?= e(url('/leave/cancel/create?ref=' . $req['id'])) ?>"><i class="fa-solid fa-rotate-left me-1"></i> ขอยกเลิกวันลา</a>
        <?php endif; ?>

        <section class="panel">
            <h3 class="panel-title mb-3">เอกสาร</h3>
            <?php require dirname(__DIR__) . '/documents/_list.php'; ?>
        </section>
    </div>

    <div class="col-lg-5">
        <section class="panel mb-4">
            <h3 class="panel-title mb-3">ลำดับการพิจารณา</h3>
            <ol class="stage-track">
                <?php foreach ($steps as $i => $step):
                    $state = $step['skipped'] ? 'skipped' : ($position === null ? 'idle' : ($position > $i ? 'done' : ($position === $i ? 'current' : 'idle'))); ?>
                    <li class="stage-step is-<?= e($state) ?>">
                        <span class="stage-dot"><i class="fa-solid <?= e($step['icon']) ?>"></i></span>
                        <div>
                            <div class="fw-semibold"><?= e($step['label']) ?></div>
                            <div class="small text-secondary"><?= $state === 'skipped' ? 'ไม่ต้องผ่านขั้นตอนนี้' : e($step['by'] ?? ($state === 'current' ? 'รอดำเนินการ' : '-')) ?></div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>

        <?php if ($isLeave): ?>
        <section class="panel mb-4">
            <h3 class="panel-title mb-3">สถิติการลาในปีงบประมาณ <?= (int) $year ?></h3>
            <table class="table table-sm mb-0">
                <thead><tr><th>ประเภท</th><th class="text-end">ลามาแล้ว</th><th class="text-end">ลาครั้งนี้</th><th class="text-end">รวมเป็น</th></tr></thead>
                <tbody>
                <?php foreach (LeaveRequest::TYPES as $key => $label): $now = $key === $req['leave_type'] ? (float) $req['days'] : 0.0; ?>
                    <tr><td><?= e($label) ?></td><td class="text-end"><?= e(fmt_days($taken[$key])) ?></td><td class="text-end"><?= $now > 0 ? e(fmt_days($now)) : '-' ?></td><td class="text-end"><?= e(fmt_days($taken[$key] + $now)) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php endif; ?>

        <?php if ($cancellations !== []): ?>
        <section class="panel mb-4">
            <h3 class="panel-title mb-3">การยกเลิกวันลา</h3>
            <?php foreach ($cancellations as $c): ?>
                <div class="small mb-1"><a href="<?= e(url('/leave/requests/' . $c['id'])) ?>"><?= e(leave_no((int) $c['id'])) ?></a> <?= e(thai_date($c['start_date'])) ?> – <?= e(thai_date($c['end_date'])) ?> (<?= e(fmt_days($c['days'])) ?> วัน) · <?= e(LeaveRequest::statusLabel($c['status'])) ?></div>
            <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <section class="panel mb-4">
            <h3 class="panel-title mb-3">ความเห็นและคำสั่ง</h3>
            <dl class="detail-grid">
                <dt>เจ้าหน้าที่</dt><dd><?= e($req['checker_comment'] ?: '-') ?></dd>
                <dt>ผู้บังคับบัญชาขั้นต้น</dt><dd><?= e($req['reviewer_comment'] ?: '-') ?></dd>
                <dt>คำสั่งผู้อนุมัติ</dt><dd><?= e($req['order_text'] ?: '-') ?></dd>
            </dl>
        </section>

        <section class="panel">
            <h3 class="panel-title mb-3">ประวัติการดำเนินการ</h3>
            <ul class="upcoming-list mb-0">
                <?php foreach ($logs as $log): ?>
                    <li class="small mb-2">
                        <span class="text-secondary"><?= e(fmt_datetime((string) $log['created_at'])) ?></span> · <?= e($log['full_name'] ?? 'ระบบ') ?> · <strong><?= e(log_label($log['action'])) ?></strong>
                        <?= $log['note'] ? '<div class="text-secondary">' . e($log['note']) . '</div>' : '' ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</div>
