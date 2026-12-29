<?php
/** @var array $user @var bool $isOfficer @var array $counts @var int $utilization @var int $freeRooms @var int $activeRooms
 *  @var array $upcoming @var array $trend @var array $roomUsage @var array $statusMix @var array $vehicle @var array $pending @var array $away @var array $balance @var string $pageTitle */
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$firstName = explode(' ', (string) $user?->fullName)[0];

$trendCfg = json_encode([
    'type' => 'line',
    'data' => ['labels' => $trend['labels'], 'datasets' => [[
        'label' => 'อนุมัติแล้ว', 'data' => $trend['values'], 'borderColor' => '#1d6fd8',
        'backgroundColor' => 'rgba(29,111,216,.14)', 'fill' => true, 'tension' => 0.35, 'pointRadius' => 3,
    ]]],
    'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]],
        'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]], 'x' => ['grid' => ['display' => false]]]],
], $jsonFlags);

$roomCfg = json_encode([
    'type' => 'bar',
    'data' => ['labels' => $roomUsage['labels'], 'datasets' => [[
        'label' => 'ครั้งที่อนุมัติ', 'data' => $roomUsage['values'], 'backgroundColor' => '#38a3f1',
        'borderRadius' => 8, 'maxBarThickness' => 26,
    ]]],
    'options' => ['indexAxis' => 'y', 'responsive' => true, 'maintainAspectRatio' => false,
        'plugins' => ['legend' => ['display' => false]],
        'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]], 'y' => ['grid' => ['display' => false]]]],
], $jsonFlags);

$mixCfg = json_encode([
    'type' => 'doughnut',
    'data' => ['labels' => $statusMix['labels'], 'datasets' => [[
        'data' => $statusMix['values'],
        'backgroundColor' => ['#f5b21a', '#22a565', '#e5484d', '#a3adb8'],
        'borderWidth' => 0,
    ]]],
    'options' => ['responsive' => true, 'maintainAspectRatio' => false, 'cutout' => '68%',
        'plugins' => ['legend' => ['position' => 'bottom', 'labels' => ['boxWidth' => 10, 'usePointStyle' => true]]]],
], $jsonFlags);
?>

<section class="hero-band mb-4">
    <div>
        <h2 class="hero-title">สวัสดี คุณ<?= e($firstName) ?></h2>
        <p class="hero-sub">
            <?= $pending['todo'] !== []
                ? 'มีคำขอรอคุณดำเนินการ ' . array_sum(array_column($pending['todo'], 'count')) . ' รายการ'
                : 'ไม่มีคำขอที่รอคุณดำเนินการ' ?>
        </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-light fw-medium" href="<?= e(url('/bookings/calendar')) ?>"><i class="fa-regular fa-calendar me-1"></i> ปฏิทินการใช้ห้อง</a>
    </div>
</section>

<nav class="module-tiles mb-4" aria-label="ยื่นคำขอ">
    <?php foreach (['rooms' => ['ขอจองห้อง', '/bookings/create'], 'zoom' => ['ขอจอง Zoom', '/zoom/create'], 'vehicles' => ['ขอใช้รถ', '/vehicles/requests/create'], 'travel' => ['ขอไปราชการ', '/travel/requests/create'], 'leave' => ['เขียนใบลา', '/leave/requests/create']] as $key => [$label, $link]):
        $waiting = array_sum(array_map(static fn (array $p): int => module_of($p['url']) === $key ? (int) $p['count'] : 0, $pending['todo'])); ?>
        <a class="module-tile" data-module="<?= $key ?>" href="<?= e(url($link)) ?>">
            <i class="<?= e(config("modules.{$key}.icon")) ?> module-tile-art" aria-hidden="true"></i>
            <span class="module-tile-title"><?= e($label) ?></span>
            <span class="module-tile-sub"><?= $waiting > 0 ? "รอคุณดำเนินการ {$waiting} รายการ" : 'ยื่นคำขอใหม่' ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<section class="row g-3 mb-4">
    <?php foreach (['todo' => ['รอคุณดำเนินการ', 'ไม่มีรายการค้าง'], 'mine' => ['คำขอของคุณที่รอผล', 'ไม่มีคำขอที่รอผล']] as $key => [$title, $empty]): ?>
    <div class="col-md-6 col-xl-4">
        <div class="panel h-100">
            <h3 class="panel-title mb-2"><?= e($title) ?></h3>
            <?php foreach ($pending[$key] as $p): ?>
                <a class="pending-row" data-module="<?= $key2 = module_of($p['url']) ?>" href="<?= e(url($p['url'])) ?>"><span><i class="<?= e(config("modules.{$key2}.icon")) ?>"></i> <?= e($p['label']) ?></span><strong><?= (int) $p['count'] ?></strong></a>
            <?php endforeach; ?>
            <?php if ($pending[$key] === []): ?><p class="small text-secondary mb-0"><?= e($empty) ?></p><?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <div class="col-xl-4">
        <div class="panel h-100">
            <h3 class="panel-title mb-2">วันนี้</h3>
            <?php foreach ([['ลา', $away['leave'], '/leave/by-date', $away['leaveList']], ['ไปราชการ', $away['travel'], '/travel/by-date', $away['travelList']]] as [$label, $count, $link, $open]): ?>
                <<?= $open ? 'a href="' . e(url($link)) . '"' : 'div' ?> class="pending-row" data-module="<?= $key2 = module_of($link) ?>"><span><i class="<?= e(config("modules.{$key2}.icon")) ?>"></i> <?= e($label) ?></span><strong><?= (int) $count ?> คน</strong></<?= $open ? 'a' : 'div' ?>>
            <?php endforeach; ?>
            <a class="pending-row" data-module="leave" href="<?= e(url('/leave/requests')) ?>"><span><i class="fa-solid fa-sun"></i> วันลาพักผ่อนของคุณคงเหลือ</span><strong><?= e(fmt_days($balance['remaining'])) ?> วัน</strong></a>
        </div>
    </div>
</section>

<h3 class="section-title" data-module="rooms"><span class="module-icon"><i class="fa-solid fa-people-roof"></i></span> ห้องประชุม</h3>
<section class="row g-3 mb-4" data-module="rooms">
    <div class="col-6 col-xl-3">
        <div class="kpi-card kpi-amber">
            <div class="kpi-icon"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="kpi-label">รออนุมัติ</div>
            <div class="kpi-value"><?= (int) $counts['pending'] ?></div>
            <div class="kpi-hint">คำขอที่รอการพิจารณา</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card kpi-teal">
            <div class="kpi-icon"><i class="fa-solid fa-circle-check"></i></div>
            <div class="kpi-label">อนุมัติแล้วทั้งหมด</div>
            <div class="kpi-value"><?= (int) $counts['approved'] ?></div>
            <div class="kpi-hint">การจองที่ได้รับอนุมัติ</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card kpi-stone">
            <div class="kpi-icon"><i class="fa-solid fa-door-open"></i></div>
            <div class="kpi-label">ห้องว่างวันนี้</div>
            <div class="kpi-value"><?= (int) $freeRooms ?><span class="kpi-unit">/<?= (int) $activeRooms ?></span></div>
            <div class="kpi-hint">ห้องที่เปิดใช้งานและยังไม่มีการจอง</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card kpi-rose">
            <div class="kpi-icon"><i class="fa-solid fa-chart-simple"></i></div>
            <div class="kpi-label">อัตราการใช้ห้องวันนี้</div>
            <div class="kpi-value"><?= (int) $utilization ?><span class="kpi-unit">%</span></div>
            <div class="progress kpi-progress"><div class="progress-bar" style="width: <?= (int) $utilization ?>%"></div></div>
        </div>
    </div>
</section>

<section class="mb-4" data-module="vehicles">
    <div class="d-flex align-items-center justify-content-between">
        <h3 class="section-title"><span class="module-icon"><i class="fa-solid fa-van-shuttle"></i></span> ยานพาหนะ</h3>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/vehicles/requests')) ?>">จัดการคำขอ</a>
    </div>
    <div class="row g-3">
        <div class="col-6 col-xl-3">
            <div class="kpi-card kpi-amber">
                <div class="kpi-icon"><i class="fa-solid fa-route"></i></div>
                <div class="kpi-label">คำขอที่รอดำเนินการ</div>
                <div class="kpi-value"><?= (int) $vehicle['open'] ?></div>
                <div class="kpi-hint">ทุกขั้นตอนการพิจารณา</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kpi-card kpi-teal">
                <div class="kpi-icon"><i class="fa-solid fa-car-side"></i></div>
                <div class="kpi-label">พาหนะที่ใช้งานอยู่ตอนนี้</div>
                <div class="kpi-value"><?= (int) $vehicle['busy'] ?><span class="kpi-unit">/<?= (int) $vehicle['total'] ?></span></div>
                <div class="kpi-hint">กำลังอยู่ระหว่างเดินทางตามคำขอที่อนุมัติ</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kpi-card kpi-stone">
                <div class="kpi-icon"><i class="fa-solid fa-road"></i></div>
                <div class="kpi-label">ระยะทางเดือนนี้</div>
                <div class="kpi-value"><?= number_format((int) $vehicle['km']) ?><span class="kpi-unit">กม.</span></div>
                <div class="kpi-hint">จากรายงานการใช้ยานพาหนะ</div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="panel h-100 p-3">
                <div class="kpi-label mb-2">เดินทางวันนี้</div>
                <?php if ($vehicle['trips'] === []): ?>
                    <div class="small text-secondary">ไม่มีการเดินทางตามคำขอที่อนุมัติ</div>
                <?php else: ?>
                    <ul class="upcoming-list mb-0">
                        <?php foreach (array_slice($vehicle['trips'], 0, 3) as $t): ?>
                            <li class="small mb-1">
                                <a href="<?= e(url('/vehicles/requests/' . $t['id'])) ?>" class="text-decoration-none link-dark">
                                    <strong><?= e($t['vehicle_name']) ?></strong> · <?= e($t['destination']) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<section class="row g-3 mb-3" data-module="rooms">
    <div class="col-lg-8">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h3 class="panel-title">แนวโน้มการจอง</h3>
                    <p class="panel-sub">จำนวนการจองที่อนุมัติ 14 วันล่าสุด</p>
                </div>
            </div>
            <div class="chart-box"><canvas data-chart="<?= e($trendCfg) ?>" aria-label="แนวโน้มการจอง"></canvas></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h3 class="panel-title">สัดส่วนสถานะ</h3>
                    <p class="panel-sub">คำขอจองห้องทั้งหมด</p>
                </div>
            </div>
            <?php if (array_sum($statusMix['values']) === 0): ?>
                <div class="empty-state"><i class="fa-solid fa-chart-pie"></i><p>ยังไม่มีคำขอจองห้อง</p></div>
            <?php else: ?>
                <div class="chart-box chart-box-sm"><canvas data-chart="<?= e($mixCfg) ?>" aria-label="สัดส่วนสถานะ"></canvas></div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="row g-3" data-module="rooms">
    <div class="col-lg-7">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h3 class="panel-title">การใช้งานรายห้อง</h3>
                    <p class="panel-sub">จำนวนการจองที่อนุมัติ 30 วันล่าสุด</p>
                </div>
            </div>
            <div class="chart-box"><canvas data-chart="<?= e($roomCfg) ?>" aria-label="การใช้งานรายห้อง"></canvas></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="panel h-100">
            <div class="panel-head">
                <div>
                    <h3 class="panel-title">การใช้ห้องที่กำลังจะถึง</h3>
                    <p class="panel-sub">รายการที่อนุมัติแล้ว</p>
                </div>
                <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/bookings?status=approved')) ?>">ดูทั้งหมด</a>
            </div>
            <?php if ($upcoming === []): ?>
                <div class="empty-state"><i class="fa-regular fa-calendar"></i><p>ยังไม่มีการจองที่อนุมัติแล้ว</p></div>
            <?php else: ?>
                <ul class="upcoming-list">
                    <?php foreach ($upcoming as $b): ?>
                        <li>
                            <a href="<?= e(url('/bookings/' . $b['id'])) ?>" class="upcoming-item">
                                <div class="date-chip">
                                    <span><?= e(substr($b['date'], 8, 2)) ?></span>
                                    <small><?= e(thai_date($b['date']) !== '-' ? explode(' ', thai_date($b['date']))[1] : '') ?></small>
                                </div>
                                <div class="min-w-0">
                                    <div class="upcoming-title"><?= e($b['purpose']) ?></div>
                                    <div class="upcoming-meta">
                                        <i class="fa-solid fa-location-dot"></i> <?= e($b['room_name']) ?> ·
                                        <?= e($b['start']) ?>–<?= e($b['end']) ?> น.
                                    </div>
                                </div>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</section>
