<?php
/** @var array $booking @var bool $isOfficer @var string $pageTitle */
$b = $booking; ?>
<div class="row g-4">
    <div class="col-lg-8">
        <section class="panel">
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <h2 class="h4 fw-semibold mb-0"><?= e($b['purpose']) ?></h2>
                <span class="status-pill status-<?= e($b['status']) ?>"><?= e(status_label($b['status'])) ?></span>
            </div>
            <dl class="detail-grid">
                <dt>ห้องประชุม</dt><dd><?= e($b['room_name']) ?> (รองรับ <?= (int) $b['room_capacity'] ?> คน)</dd>
                <dt>วันที่</dt><dd><?= e(thai_date($b['date'], true)) ?></dd>
                <dt>เวลา</dt><dd><?= e(fmt_time_range($b['start'], $b['end'])) ?></dd>
                <dt>ผู้เข้าประชุม</dt><dd><?= (int) $b['attendees'] ?> คน</dd>
                <dt>บริการเสริม</dt><dd><?= e($b['services'] ? implode(', ', $b['services']) : 'ไม่มี') ?></dd>
                <dt>ผู้จอง</dt><dd><?= e($b['requester_name']) ?> · <?= e($b['requester_dept']) ?></dd>
                <dt>วันเวลาที่จอง</dt><dd><?= e(fmt_datetime($b['created_at'])) ?></dd>
                <?php if ($b['approver_name']): ?>
                    <dt>ผู้พิจารณา</dt><dd><?= e($b['approver_name']) ?></dd>
                <?php endif; ?>
                <?php if ($b['remark']): ?>
                    <dt>หมายเหตุ</dt><dd><?= e($b['remark']) ?></dd>
                <?php endif; ?>
            </dl>
        </section>
        <section class="panel mt-4">
            <h3 class="panel-title mb-3">เอกสาร</h3>
            <?php require dirname(__DIR__) . '/documents/_list.php'; ?>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="panel">
            <h3 class="panel-title mb-3">การดำเนินการ</h3>
            <?php if ($isOfficer && $b['status'] === 'pending'): ?>
                <button type="button" class="btn btn-success w-100 mb-2" data-decide="approve"
                        data-action="<?= e(url('/bookings/' . $b['id'] . '/approve')) ?>">อนุมัติ</button>
                <button type="button" class="btn btn-outline-danger w-100" data-decide="reject"
                        data-action="<?= e(url('/bookings/' . $b['id'] . '/reject')) ?>">ไม่อนุมัติ</button>
            <?php else: ?>
                <p class="small text-secondary mb-0">ไม่มีการดำเนินการที่ต้องทำเพิ่มเติม</p>
            <?php endif; ?>
            <a href="<?= e(url('/bookings')) ?>" class="btn btn-outline-secondary w-100 mt-3">กลับไปรายการจอง</a>
        </section>
    </div>
</div>
