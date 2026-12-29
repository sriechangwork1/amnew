<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Models\LeaveAdmin;
use App\Models\TravelAdmin;

$user = Auth::user();
$isOfficer = Auth::isOfficer();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = (string) parse_url(url(), PHP_URL_PATH);
$path = '/' . ltrim(str_starts_with($path, $basePath) ? substr($path, strlen($basePath)) : $path, '/');
$isActive = static fn (string $prefix): string => str_starts_with($path, $prefix) ? 'is-active' : '';

$leaveChecker = $user !== null && LeaveAdmin::isChecker($user->id);
$leaveManager = $isOfficer || $leaveChecker;
$leaveRoles = $user !== null ? LeaveAdmin::actingRoles($user->id) : ['reviewer' => false, 'approver' => false];
$vacationForm = $path === '/leave/requests/create' && ($_GET['type'] ?? '') === 'vacation';
$statsType = (string) ($_GET['type'] ?? '');
$leaveMenu = array_filter([
    ['/leave/requests/create', 'fa-solid fa-notes-medical', 'ลาป่วย ลากิจ ลาคลอด', $path === '/leave/requests/create' && !$vacationForm],
    ['/leave/requests/create?type=vacation', 'fa-solid fa-umbrella-beach', 'ลาพักผ่อน', $vacationForm],
    ['/leave/requests', 'fa-regular fa-folder-open', 'ทะเบียนการลาของฉัน', $path === '/leave/requests' || preg_match('#^/leave/requests/\d+#', $path) === 1],
    ['/leave/cancel', 'fa-solid fa-rotate-left', 'ขอยกเลิกวันลา', str_starts_with($path, '/leave/cancel')],
    ['/leave/handover', 'fa-regular fa-handshake', 'รับมอบงาน', str_starts_with($path, '/leave/handover')],
    $leaveChecker ? ['/leave/checker', 'fa-solid fa-user-pen', 'ตรวจสอบใบลา', $path === '/leave/checker'] : null,
    $leaveRoles['reviewer'] ? ['/leave/reviewer', 'fa-solid fa-comments', 'ให้ความเห็นชอบ', $path === '/leave/reviewer'] : null,
    $leaveRoles['approver'] ? ['/leave/grant', 'fa-solid fa-stamp', 'อนุมัติ / คำสั่ง', $path === '/leave/grant'] : null,
    $leaveManager ? ['/leave/by-date', 'fa-regular fa-calendar-xmark', 'รายการลาวันนี้', $path === '/leave/by-date'] : null,
    $leaveManager ? ['/leave/register', 'fa-solid fa-table-list', 'ทะเบียนการลาทั้งหมด', $path === '/leave/register'] : null,
    $leaveManager ? ['/leave/balances', 'fa-solid fa-scale-balanced', 'ทะเบียนวันลาสะสม', $path === '/leave/balances'] : null,
    $leaveManager ? ['/leave/stats?type=sick,personal,maternity', 'fa-solid fa-chart-column', 'สถิติลาป่วย กิจ คลอด', $path === '/leave/stats' && $statsType !== 'vacation'] : null,
    $leaveManager ? ['/leave/stats?type=vacation', 'fa-solid fa-chart-column', 'สถิติลาพักผ่อน', $path === '/leave/stats' && $statsType === 'vacation'] : null,
    $leaveManager ? ['/leave/stats/schools', 'fa-solid fa-school', 'สถิติลา ผอ.โรงเรียน', $path === '/leave/stats/schools'] : null,
    $isOfficer ? ['/leave/settings/staff', 'fa-solid fa-user-gear', 'ตั้งค่าการลา', str_starts_with($path, '/leave/settings')] : null,
]);

$module = module_of($path);
$modules = config('modules');
$menus = [
    'rooms' => array_filter([
        ['/bookings/calendar', 'fa-regular fa-calendar-days', 'ปฏิทินการใช้ห้อง', $isActive('/bookings/calendar') !== ''],
        ['/bookings/create', 'fa-solid fa-circle-plus', 'ขอจองห้อง', $isActive('/bookings/create') !== ''],
        ['/bookings', 'fa-solid fa-list-check', $isOfficer ? 'รายการจอง / อนุมัติ' : 'รายการจองของฉัน', $path === '/bookings' || preg_match('#^/bookings/\d+#', $path) === 1],
        $isOfficer ? ['/rooms', 'fa-solid fa-door-open', 'ตั้งค่าห้องประชุม', $isActive('/rooms') !== ''] : null,
    ]),
    'zoom' => array_filter([
        ['/zoom/schedule', 'fa-regular fa-calendar-days', 'ตารางการใช้ Zoom', $path === '/zoom/schedule'],
        ['/zoom/create', 'fa-solid fa-circle-plus', 'ขอจอง Zoom', $path === '/zoom/create'],
        ['/zoom', 'fa-solid fa-list-check', $isOfficer ? 'รายการจอง / อนุมัติ' : 'รายการจองของฉัน', $path === '/zoom' || preg_match('#^/zoom/\d+#', $path) === 1],
        $isOfficer ? ['/zoom/settings', 'fa-solid fa-gears', 'ตั้งค่า Zoom', $path === '/zoom/settings'] : null,
    ]),
    'vehicles' => array_filter([
        ['/vehicles/requests', 'fa-solid fa-car-side', $isOfficer ? 'ขอใช้ยานพาหนะ / ตรวจสอบ' : 'ขอใช้ยานพาหนะ', $isActive('/vehicles/requests') !== ''],
        ['/vehicles/reports', 'fa-solid fa-gauge-high', 'รายงานการใช้ยานพาหนะ', $isActive('/vehicles/reports') !== ''],
        $isOfficer ? ['/vehicles/settings', 'fa-solid fa-gears', 'ตั้งค่ายานพาหนะ', $isActive('/vehicles/settings') !== ''] : null,
    ]),
    'travel' => array_filter([
        ['/travel/requests', 'fa-solid fa-suitcase-rolling', $isOfficer ? 'ขออนุญาต / ตรวจสอบ' : 'ขออนุญาตไปราชการ', $isActive('/travel/requests') !== ''],
        $user !== null && TravelAdmin::isStaff($user) ? ['/travel/by-date', 'fa-regular fa-calendar-days', 'รายการไปราชการตามวัน', $isActive('/travel/by-date') !== ''] : null,
        $isOfficer ? ['/travel/settings', 'fa-solid fa-user-gear', 'ตั้งค่าผู้พิจารณา', $isActive('/travel/settings') !== ''] : null,
    ]),
    'leave' => $leaveMenu,
    'system' => $isOfficer ? [
        ['/settings/users', 'fa-solid fa-users-gear', 'ผู้ใช้งาน', $isActive('/settings/users') !== ''],
        ['/settings/budget-years', 'fa-solid fa-calendar-check', 'ปีงบประมาณ', $isActive('/settings/budget-years') !== ''],
        ['/settings/holidays', 'fa-solid fa-flag', 'วันหยุดราชการ', $isActive('/settings/holidays') !== ''],
    ] : [],
];
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <title><?= e($pageTitle ?? '') ?> · <?= e(config('app.name')) ?></title>

    <link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/datatables.net-bs5@2.1.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="<?= e(asset('js/tailwind-config.js')) ?>"></script>
</head>
<body class="app-body" data-module="<?= e($module) ?>"
      data-flash-success="<?= e(flash('success')) ?>"
      data-flash-error="<?= e(flash('error')) ?>">

<div class="app-shell d-flex">
    <aside class="app-sidebar">
        <div class="brand" data-module="home">
            <div class="brand-mark"><i class="fa-solid fa-building-columns"></i></div>
            <div>
                <div class="brand-title">ระบบงานสำนักงาน</div>
                <div class="brand-sub">มัธยมศึกษามหาสารคาม</div>
            </div>
        </div>

        <button type="button" class="btn btn-outline-secondary btn-sm nav-toggle" data-nav-toggle aria-expanded="false" aria-controls="main-nav"><i class="fa-solid fa-bars"></i> เมนู</button>
        <nav id="main-nav" class="nav-section">
            <a class="nav-home <?= $module === 'home' && $path !== '/password' ? 'is-active' : '' ?>" data-module="home" href="<?= e(url('/dashboard')) ?>">
                <span class="module-icon"><i class="fa-solid fa-house"></i></span> แดชบอร์ด
            </a>
            <?php foreach (array_filter($menus) as $key => $items): ?>
                <details class="nav-group" name="main-nav" data-module="<?= e($key) ?>" <?= $module === $key ? 'open' : '' ?>>
                    <summary><span class="module-icon"><i class="<?= e($modules[$key]['icon']) ?>"></i></span> <?= e($modules[$key]['name']) ?> <i class="fa-solid fa-chevron-down nav-chevron"></i></summary>
                    <?php foreach ($items as [$href, $icon, $label, $active]): ?>
                        <a class="nav-link-item <?= $active ? 'is-active' : '' ?>" <?= $active ? 'aria-current="page"' : '' ?> href="<?= e(url($href)) ?>"><i class="<?= e($icon) ?>"></i> <?= e($label) ?></a>
                    <?php endforeach; ?>
                </details>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-user">
            <div class="avatar"><?= e(mb_substr($user?->fullName ?? '?', 0, 1)) ?></div>
            <div class="min-w-0">
                <div class="user-name"><?= e($user?->fullName) ?></div>
                <div class="user-role"><?= $isOfficer ? 'เจ้าหน้าที่ระบบ' : 'ผู้ใช้งาน' ?> · <?= e($user?->department) ?></div>
            </div>
            <?php if ($user?->hasPassword()): ?>
            <a class="btn btn-sm btn-link text-secondary p-1 ms-auto" href="<?= e(url('/password')) ?>" title="เปลี่ยนรหัสผ่าน" aria-label="เปลี่ยนรหัสผ่าน"><i class="fa-solid fa-key"></i></a>
            <?php endif; ?>
            <form method="post" class="<?= $user?->hasPassword() ? '' : 'ms-auto' ?>" action="<?= e(url('/logout')) ?>">
                <input type="hidden" name="_token" value="<?= e(Csrf::token()) ?>">
                <button class="btn btn-sm btn-link text-secondary p-1" title="ออกจากระบบ" aria-label="ออกจากระบบ">
                    <i class="fa-solid fa-right-from-bracket"></i>
                </button>
            </form>
        </div>
    </aside>

    <main class="app-main flex-grow-1">
        <header class="page-header">
            <div class="page-heading">
                <span class="module-icon module-icon-lg"><i class="<?= e($modules[$module]['icon']) ?>"></i></span>
                <div class="min-w-0">
                    <p class="eyebrow"><?= e($module === 'home' ? config('app.office') : $modules[$module]['name']) ?></p>
                    <h1 class="page-title"><?= e($pageTitle ?? '') ?></h1>
                </div>
            </div>
            <div class="page-actions">
                <?= $headerActions ?? '' ?>
            </div>
        </header>

        <?= $content ?>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net@2.1.8/js/dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-bs5@2.1.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
