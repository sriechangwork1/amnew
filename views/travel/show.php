<?php
/** @var array $req @var array $dates @var array $logs @var ?array $stage @var bool $canAct @var bool $isOwner @var bool $isStaff @var string $pageTitle */
use App\Services\TravelService;

$order = ['submitted' => 0, 'clerk_checked' => 1, 'reviewed' => 2, 'approved' => 3];
$current = $order[$req['status']] ?? null;
$skip = (bool) $req['skip_reviewer'];
$steps = [
    ['label' => 'เจ้าหน้าที่ (ความเห็นขั้นต้น)', 'by' => $req['clerk_name'] ?? null, 'icon' => 'fa-user-pen', 'skipped' => false],
    ['label' => 'ผู้บังคับบัญชาขั้นต้น (ให้ความเห็นชอบ)', 'by' => $req['reviewer_name'] ?? null, 'icon' => 'fa-comments', 'skipped' => $skip],
    ['label' => 'ผู้อนุมัติ (อนุมัติ / คำสั่ง)', 'by' => $req['approver_name'] ?? null, 'icon' => 'fa-stamp', 'skipped' => false],
];
$stepIndex = [0 => 0, 1 => 1, 2 => 2];
$isFinal = in_array($req['status'], ['approved', 'rejected', 'cancelled'], true);
$stepState = static function (int $i) use ($current, $skip): string {
    if ($current === null) return 'idle';
    if ($i === 1 && $skip) return 'skipped';
    $position = $i === 0 ? 0 : ($i === 1 ? 1 : 2);
    if ($current > $position) return 'done';
    return $current === $position ? 'current' : 'idle';
};
$actorLabel = ['clerk' => 'เจ้าหน้าที่', 'reviewer' => 'ผู้บังคับบัญชาขั้นต้น', 'approver' => 'ผู้อนุมัติ'];
$actor = $stage['actor'] ?? null;
$commentLabel = match ($actor) {
    'clerk'    => 'ความเห็นของเจ้าหน้าที่',
    'reviewer' => 'ความเห็นของผู้บังคับบัญชาขั้นต้น',
    'approver' => 'คำสั่ง',
    default    => 'ความเห็น',
};
?>
<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <a href="<?= e(url('/travel/requests')) ?>" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i> กลับ</a>
    <span class="fw-semibold"><?= e(travel_no((int) $req['id'])) ?></span>
    <span class="status-pill status-<?= e($req['status']) ?>"><?= e(status_label($req['status'])) ?></span>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="panel mb-4">
            <h3 class="panel-title mb-3">รายละเอียดการขออนุญาตไปราชการ</h3>
            <dl class="detail-grid">
                <dt>ผู้ขออนุญาต</dt><dd><?= e($req['requester_name']) ?> · <?= e($req['requester_dept']) ?></dd>
                <dt>วันที่ขออนุญาต</dt><dd><?= e(fmt_datetime((string) $req['created_at'])) ?></dd>
                <dt>เรื่องไปราชการ</dt><dd><?= e($req['subject']) ?></dd>
                <dt>สถานที่ไปราชการ</dt><dd><?= e($req['destination']) ?></dd>
                <dt>วันไปราชการ</dt>
                <dd>
                    <?php foreach ($dates as $d): ?>
                        <div><?= e(thai_date($d, true)) ?></div>
                    <?php endforeach; ?>
                    <div class="small text-secondary">รวม <?= count($dates) ?> วัน</div>
                </dd>
                <dt>พาหนะ</dt><dd><?= e($req['vehicle'] ?: '-') ?></dd>
                <dt>ผู้อนุมัติ</dt><dd><?= e($req['approver_name'] ?? '-') ?></dd>
            </dl>
        </section>

        <section class="panel mb-4">
            <h3 class="panel-title mb-3">เอกสาร</h3>
            <?php require dirname(__DIR__) . '/documents/_list.php'; ?>
        </section>

        <?php if ($canAct): ?>
        <section class="panel mb-4 decision-panel">
            <h3 class="panel-title mb-1">ขั้นตอนของคุณ: <?= e($actorLabel[$actor] ?? '') ?></h3>
            <p class="panel-sub mb-3">ระบุความเห็นแล้วเลือกเห็นชอบเพื่อส่งต่อ หรือไม่อนุมัติ (ต้องระบุเหตุผล)</p>
            <form method="post" action="<?= e(url('/travel/requests/' . $req['id'] . '/decide')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="decision" value="">
                <div class="mb-3">
                    <label class="form-label fw-medium" for="remark"><?= e($commentLabel) ?></label>
                    <textarea id="remark" name="remark" rows="3" maxlength="1000" class="form-control"></textarea>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-outline-danger" data-set-decision="reject"><i class="fa-solid fa-ban me-1"></i> ไม่อนุมัติ</button>
                    <button type="button" class="btn btn-success" data-set-decision="approve">
                        <i class="fa-solid fa-circle-check me-1"></i> <?= $actor === 'approver' ? 'อนุมัติ' : 'เห็นชอบและส่งต่อ' ?>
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

        <?php if ($isOwner && $req['status'] === 'submitted'): ?>
            <form method="post" action="<?= e(url('/travel/requests/' . $req['id'] . '/cancel')) ?>" data-confirm="ยืนยันยกเลิกคำขอนี้หรือไม่?">
                <?= csrf_field() ?>
                <button class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-xmark me-1"></i> ยกเลิกคำขอ</button>
            </form>
        <?php endif; ?>

        <?php if ($isOwner && $req['status'] === 'approved'): ?>
        <section class="panel mt-4">
            <h3 class="panel-title mb-1">รายงานผลการเดินทาง</h3>
            <p class="panel-sub mb-3"><?= $req['reported_at'] ? 'บันทึกล่าสุดเมื่อ ' . e(fmt_datetime((string) $req['reported_at'])) : 'ยังไม่มีรายงาน' ?></p>
            <form method="post" action="<?= e(url('/travel/requests/' . $req['id'] . '/report')) ?>">
                <?= csrf_field() ?>
                <textarea name="report_text" rows="4" maxlength="2000" class="form-control mb-3" required><?= e((string) ($req['report_text'] ?? '')) ?></textarea>
                <button class="btn btn-primary btn-sm">บันทึกรายงาน</button>
            </form>
        </section>
        <?php elseif ($req['report_text']): ?>
        <section class="panel mt-4">
            <h3 class="panel-title mb-2">รายงานผลการเดินทาง</h3>
            <p class="mb-0" style="white-space: pre-line"><?= e($req['report_text']) ?></p>
        </section>
        <?php endif; ?>
    </div>

    <div class="col-lg-5">
        <section class="panel mb-4">
            <h3 class="panel-title mb-3">ลำดับการพิจารณา</h3>
            <ol class="stage-track">
                <?php foreach ($steps as $i => $step):
                    $state = $stepState($i);
                ?>
                    <li class="stage-step is-<?= e($state) ?>">
                        <span class="stage-dot"><i class="fa-solid <?= e($step['icon']) ?>"></i></span>
                        <div>
                            <div class="fw-semibold"><?= e($step['label']) ?></div>
                            <div class="small text-secondary">
                                <?php if ($state === 'skipped'): ?>
                                    ไม่ต้องผ่านขั้นตอนนี้
                                <?php else: ?>
                                    <?= $step['by'] ? e($step['by']) : ($state === 'current' ? 'รอดำเนินการ' : '-') ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>

        <section class="panel mb-4">
            <h3 class="panel-title mb-3">ความเห็นและคำสั่ง</h3>
            <dl class="detail-grid">
                <dt>ความเห็นเจ้าหน้าที่</dt><dd><?= e($req['clerk_comment'] ?: '-') ?></dd>
                <dt>ความเห็นผู้บังคับบัญชาขั้นต้น</dt><dd><?= e($req['reviewer_comment'] ?: '-') ?></dd>
                <dt>คำสั่งผู้อนุมัติ</dt><dd><?= e($req['order_text'] ?: '-') ?></dd>
            </dl>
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
