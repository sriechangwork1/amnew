<?php /** @var string $date @var array $accounts @var array $bookings */
$day = static fn (string $move): string => e(url('/zoom/schedule?date=' . date('Y-m-d', strtotime("{$date} {$move}")))); ?>
<div class="panel mb-3 d-flex flex-wrap align-items-center gap-2">
    <a class="btn btn-outline-secondary btn-sm" href="<?= $day('-1 day') ?>" aria-label="วันก่อนหน้า"><i class="fa-solid fa-chevron-left"></i></a>
    <h2 class="h5 fw-semibold mb-0 px-2"><?= e(thai_date($date, true)) ?></h2>
    <a class="btn btn-outline-secondary btn-sm" href="<?= $day('+1 day') ?>" aria-label="วันถัดไป"><i class="fa-solid fa-chevron-right"></i></a>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/zoom/schedule')) ?>">วันนี้</a>
    <?php if ($date >= date('Y-m-d')): ?><a class="btn btn-primary btn-sm ms-auto" href="<?= e(url('/zoom/create?date=' . $date)) ?>"><i class="fa-solid fa-plus me-1"></i> ขอจองวันที่นี้</a><?php endif; ?>
</div>
<?php if ($accounts === []): ?><div class="panel text-secondary">ยังไม่มีบัญชี Zoom ที่เปิดใช้งาน</div><?php endif; ?>
<div class="row g-3">
    <?php foreach ($accounts as $a): $used = array_filter($bookings, static fn (array $b): bool => $b['account_id'] === $a['id']); ?>
        <div class="col-md-6 col-xl-4">
            <section class="panel h-100">
                <h3 class="panel-title mb-3"><i class="fa-solid fa-video me-2"></i><?= e($a['name']) ?></h3>
                <?php foreach ($used as $b): ?>
                    <div class="border-top py-2">
                        <div class="d-flex justify-content-between gap-2"><span class="fw-medium"><?= e(fmt_time_range($b['start'], $b['end'])) ?></span><span class="status-pill status-<?= e($b['status']) ?>"><?= e(status_label($b['status'])) ?></span></div>
                        <div class="small text-secondary"><?= e($b['topic']) ?> · <?= e($b['organization']) ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if ($used === []): ?><p class="text-secondary mb-0">ว่างทั้งวัน</p><?php endif; ?>
            </section>
        </div>
    <?php endforeach; ?>
</div>
