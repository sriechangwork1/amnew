<?php
/** @var string $date @var array $rooms @var array $bookings @var bool $isOfficer @var string $prev @var string $next @var string $today @var string $pageTitle */
$dayStart = 8 * 60;
$span = 9 * 60;
$grouped = [];
foreach ($bookings as $b) {
    $grouped[$b['room_id']][] = $b;
}
$hm = static fn (string $t): int => ((int) substr($t, 0, 2)) * 60 + (int) substr($t, 3, 2);
ob_start(); ?>
<a class="btn btn-primary btn-sm" href="<?= e(url('/bookings/create?date=' . $date)) ?>"><i class="fa-solid fa-plus me-1"></i> ขอจองห้อง</a>
<?php $headerActions = ob_get_clean(); ?>

<section class="panel mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="btn-group" role="group" aria-label="เลื่อนวัน">
            <a class="btn btn-outline-secondary btn-sm" href="?date=<?= e($prev) ?>" aria-label="วันก่อนหน้า"><i class="fa-solid fa-chevron-left"></i></a>
            <a class="btn btn-outline-secondary btn-sm" href="?date=<?= e($today) ?>">วันนี้</a>
            <a class="btn btn-outline-secondary btn-sm" href="?date=<?= e($next) ?>" aria-label="วันถัดไป"><i class="fa-solid fa-chevron-right"></i></a>
        </div>
        <form method="get" class="d-flex gap-2">
            <input type="date" name="date" value="<?= e($date) ?>" class="form-control form-control-sm" style="width:auto">
            <button class="btn btn-sm btn-outline-secondary">ไปที่วันนี้</button>
        </form>
        <div class="ms-auto fw-semibold"><?= e(thai_date($date, true)) ?></div>
    </div>
</section>

<section class="panel p-0 overflow-hidden mb-3">
    <div class="timeline">
        <div class="timeline-row timeline-head">
            <div class="timeline-label">ห้องประชุม</div>
            <div class="timeline-track">
                <?php for ($i = 0; $i < 9; $i++): ?>
                    <span class="hour-label" style="left: <?= $i / 9 * 100 ?>%"><?= sprintf('%02d.00', 8 + $i) ?></span>
                <?php endfor; ?>
            </div>
        </div>

        <?php foreach ($rooms as $room): ?>
            <div class="timeline-row">
                <div class="timeline-label">
                    <div class="room-name"><?= e($room['name']) ?></div>
                    <div class="room-meta"><?= (int) $room['capacity'] ?> ที่นั่ง<?= $room['active'] ? '' : ' · ปิดใช้งาน' ?></div>
                </div>
                <div class="timeline-track">
                    <?php for ($i = 0; $i <= 9; $i++): ?>
                        <span class="grid-line" style="left: <?= $i / 9 * 100 ?>%"></span>
                    <?php endfor; ?>

                    <?php if (!$room['active']): ?>
                        <div class="room-closed">ห้องปิดใช้งานชั่วคราว</div>
                    <?php endif; ?>

                    <?php foreach ($grouped[$room['id']] ?? [] as $b):
                        $s = $hm($b['start']) - $dayStart;
                        $e = $hm($b['end']) - $dayStart; ?>
                        <a href="<?= e(url('/bookings/' . $b['id'])) ?>"
                           class="slot slot-<?= e($b['status']) ?>"
                           title="<?= e($b['purpose']) ?>"
                           style="left: <?= max(0, $s) / $span * 100 ?>%; width: <?= ($e - $s) / $span * 100 ?>%">
                            <span class="slot-title"><?= e($b['purpose']) ?></span>
                            <span class="slot-meta"><?= e($b['start']) ?>–<?= e($b['end']) ?> · <?= e($b['requester_name']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="d-flex flex-wrap gap-3 small text-secondary">
    <span><span class="legend-dot slot-approved"></span> อนุมัติแล้ว</span>
    <span><span class="legend-dot slot-pending"></span> รออนุมัติ</span>
    <span>เวลาให้บริการ 08.00–17.00 น.</span>
    <?php if ($isOfficer): ?><span>คลิกที่รายการเพื่ออนุมัติหรือไม่อนุมัติ</span><?php endif; ?>
</div>
