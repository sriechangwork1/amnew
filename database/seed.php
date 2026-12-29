<?php

declare(strict_types=1);

/**
 * Seeds demo data. Run once after schema.sql:  php database/seed.php
 * Demo password for every account is "Password123!" — change it before production.
 * Refuses to run when APP_ENV=production, because it erases every table (override: --force).
 * All names, plates and phone numbers below are fictional.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
if (is_file($root . '/.env')) {
    Dotenv\Dotenv::createImmutable($root)->safeLoad();
}

if (($_ENV['APP_ENV'] ?? 'production') === 'production' && !in_array('--force', $argv, true)) {
    fwrite(STDERR, "APP_ENV=production: seed.php erases all data. Use --force if that is really what you want.\n");
    exit(1);
}

$cfg = require $root . '/config/database.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $cfg['host'], $cfg['port'], $cfg['database'], $cfg['charset']),
    $cfg['username'],
    $cfg['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
);

// TRUNCATE causes an implicit commit in MySQL, so no transaction wrapper here.
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'user_logs', 'document_logs', 'documents', 'drive_folders', 'login_attempts', 'holidays', 'budget_years',
    'leave_request_logs', 'leave_requests', 'leave_balances', 'leave_school_approvers', 'leave_assignments',
    'leave_delegates', 'leave_staff',
    'travel_request_logs', 'travel_request_dates', 'travel_requests', 'travel_delegates',
    'travel_assignments', 'travel_staff',
    'vehicle_request_logs', 'vehicle_reports', 'vehicle_requests', 'vehicle_permissions',
    'drivers', 'vehicles', 'vehicle_types', 'zoom_booking_logs', 'zoom_bookings', 'zoom_accounts', 'booking_logs', 'bookings', 'rooms', 'users',
] as $table) {
    $pdo->exec("TRUNCATE TABLE {$table}");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

// ----- ห้องประชุม -----
$rooms = [
    ['ห้องประชุมพระเทพสิทธาจารย์', 40, 'โปรเจคเตอร์,ไมค์ลอย,ระบบ Video Conference', 1],
    ['ห้องประชุม 150 ปีเมืองมหาสารคาม', 60, 'โปรเจคเตอร์,ไมค์ลอย,เครื่องเสียง', 1],
    ['ห้องประชุมพุทธกันทรวิชัย', 25, 'จอ LED,ไวท์บอร์ด', 1],
    ['ห้องประชุมเล็กชั้น 2', 12, 'ทีวีจอใหญ่', 0],
];
$stmt = $pdo->prepare('INSERT INTO rooms (name, capacity, equipment, is_active) VALUES (?, ?, ?, ?)');
foreach ($rooms as $room) {
    $stmt->execute($room);
}

// ----- ผู้ใช้งาน -----
$hash = password_hash('Password123!', PASSWORD_DEFAULT);
$users = [
    // username, ชื่อ, หน่วยงาน, สิทธิ์, อีเมล, ตำแหน่ง
    ['officer', 'อรทัย เจริญสุข', 'งานอาคารสถานที่', 'officer', 'officer@example.go.th', 'เจ้าพนักงานธุรการชำนาญงาน'],
    ['requester', 'ณัฐพล พรหมสุวรรณ', 'กลุ่มพัฒนาหลักสูตร', 'requester', 'requester@example.go.th', 'ศึกษานิเทศก์ชำนาญการ'],
    ['reviewer', 'นายวิชัย มั่นคง', 'กลุ่มบริหารงานการเงิน', 'requester', 'reviewer@example.go.th', 'ผู้อำนวยการกลุ่ม'],
    ['director', 'นางสาวสมศรี ใจดี', 'ฝ่ายอำนวยการ', 'requester', 'director@example.go.th', 'ผู้อำนวยการ สพม.มหาสารคาม'],
    ['deputy', 'นายธนา รุ่งเรือง', 'ฝ่ายอำนวยการ', 'requester', 'deputy@example.go.th', 'รองผู้อำนวยการ สพม.มหาสารคาม'],
    ['school', 'นางมาลี ศรีสุข', 'โรงเรียนตัวอย่างวิทยา', 'requester', 'school@example.go.th', 'ผู้อำนวยการโรงเรียน'],
];
$stmt = $pdo->prepare('INSERT INTO users (username, password_hash, full_name, department, role, email, position, must_change_password) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
$uid = [];
foreach ($users as [$username, $name, $dept, $role, $email, $position]) {
    $stmt->execute([$username, $hash, $name, $dept, $role, $email, $position]);
    $uid[$username] = (int) $pdo->lastInsertId();
}

// ----- สิทธิ์ขั้นตอนยานพาหนะ -----
$stmt = $pdo->prepare('INSERT INTO vehicle_permissions (user_id, role) VALUES (?, ?)');
$stmt->execute([$uid['officer'], 'checker']);
$stmt->execute([$uid['reviewer'], 'reviewer']);
$stmt->execute([$uid['director'], 'approver']);

// ----- ประเภท / พาหนะ / พนักงานขับรถ -----
$pdo->exec("INSERT INTO vehicle_types (name) VALUES ('รถตู้'), ('รถกระบะ')");
$typeId = [
    'รถตู้'    => (int) $pdo->query("SELECT id FROM vehicle_types WHERE name = 'รถตู้'")->fetchColumn(),
    'รถกระบะ' => (int) $pdo->query("SELECT id FROM vehicle_types WHERE name = 'รถกระบะ'")->fetchColumn(),
];
$stmt = $pdo->prepare('INSERT INTO vehicles (type_id, name, plate, seats, is_active) VALUES (?, ?, ?, ?, ?)');
$stmt->execute([$typeId['รถตู้'], 'รถตู้โดยสาร 01', 'ฮค 1001 มค', 12, 1]);
$stmt->execute([$typeId['รถตู้'], 'รถตู้โดยสาร 02', 'ฮค 1002 มค', 12, 1]);
$stmt->execute([$typeId['รถกระบะ'], 'รถกระบะ 01', 'ฮค 2001 มค', 3, 1]);
$stmt->execute([$typeId['รถตู้'], 'รถตู้สำรอง', 'ฮค 1009 มค', 12, 0]);

$pdo->exec("INSERT INTO drivers (full_name, phone, is_active) VALUES
    ('นายสมชาย ขับดี', '081-000-0001', 1),
    ('นายประเสริฐ ไมล์น้อย', '081-000-0002', 1),
    ('นายวีระ ถนนดี', '081-000-0003', 1)");
$driverId = fn (string $name): int => (int) $pdo->query("SELECT id FROM drivers WHERE full_name = " . $pdo->quote($name))->fetchColumn();
$vehicleId = fn (string $plate): int => (int) $pdo->query("SELECT id FROM vehicles WHERE plate = " . $pdo->quote($plate))->fetchColumn();

// ----- คำขอตัวอย่าง -----
$requestDefaults = [
    'user_id' => null, 'vehicle_id' => null, 'destination' => '', 'purpose' => '',
    'start_at' => null, 'end_at' => null, 'passengers' => 0, 'controller_name' => '',
    'fuel_source' => 'none', 'fuel_activity' => null, 'fuel_amount' => null,
    'self_drive' => 0, 'private_car' => 0, 'private_plate' => null, 'private_driver' => null,
    'driver_id' => null, 'status' => 'pending', 'checker_id' => null, 'reviewer_id' => null,
    'approver_id' => null, 'decided_at' => null,
];
$insertRequest = function (array $r) use ($pdo, $requestDefaults): int {
    $row = array_merge($requestDefaults, $r);
    $cols = array_keys($row);
    $pdo->prepare('INSERT INTO vehicle_requests (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')')
        ->execute($row);
    return (int) $pdo->lastInsertId();
};

// 1) รอตรวจสอบ
$insertRequest([
    'user_id' => $uid['requester'], 'vehicle_id' => $vehicleId('ฮค 1001 มค'),
    'destination' => 'โรงเรียนสารคามพิทยาคม', 'purpose' => 'นิเทศติดตามการจัดการเรียนการสอน',
    'start_at' => date('Y-m-d 08:30:00', strtotime('+1 day')), 'end_at' => date('Y-m-d 17:00:00', strtotime('+1 day')),
    'passengers' => 2, 'controller_name' => 'นางวริภา สายรัตน์',
    'fuel_source' => 'central', 'status' => 'pending',
]);

// 2) อนุมัติแล้ว (ขับโดยพนักงานขับรถ)
$insertRequest([
    'user_id' => $uid['requester'], 'vehicle_id' => $vehicleId('ฮค 1002 มค'),
    'destination' => 'สำนักงาน กศจ. มหาสารคาม', 'purpose' => 'ประชุมคณะกรรมการ',
    'start_at' => date('Y-m-d 09:00:00', strtotime('+3 day')), 'end_at' => date('Y-m-d 12:00:00', strtotime('+3 day')),
    'passengers' => 4, 'controller_name' => 'นายอนุชา ใจงาม',
    'fuel_source' => 'none', 'driver_id' => $driverId('นายประเสริฐ ไมล์น้อย'), 'status' => 'approved',
    'checker_id' => $uid['officer'], 'reviewer_id' => $uid['reviewer'], 'approver_id' => $uid['director'],
    'decided_at' => date('Y-m-d H:i:s'),
]);

// 3) อนุมัติแล้วและมีรายงานการใช้งานย้อนหลัง
$pastRequest = $insertRequest([
    'user_id' => $uid['requester'], 'vehicle_id' => $vehicleId('ฮค 2001 มค'),
    'destination' => 'ศูนย์วิทยาศาสตร์', 'purpose' => 'ส่งอุปกรณ์การเรียนการสอน',
    'start_at' => date('Y-m-d 08:00:00', strtotime('-5 day')), 'end_at' => date('Y-m-d 16:30:00', strtotime('-5 day')),
    'passengers' => 1, 'controller_name' => 'นายสุรชัย ตั้งใจ',
    'fuel_source' => 'project', 'fuel_activity' => 'โครงการพัฒนาครูวิทยาศาสตร์', 'fuel_amount' => 1500.00,
    'driver_id' => $driverId('นายสมชาย ขับดี'), 'status' => 'approved',
    'checker_id' => $uid['officer'], 'reviewer_id' => $uid['reviewer'], 'approver_id' => $uid['director'],
    'decided_at' => date('Y-m-d H:i:s', strtotime('-6 day')),
]);
$pdo->prepare('INSERT INTO vehicle_reports (request_id, reporter_id, report_date, odometer_start, odometer_end, fuel_remaining, remark)
               VALUES (:r, :u, :d, :s, :e, :f, :m)')
    ->execute([
        'r' => $pastRequest, 'u' => $uid['officer'], 'd' => date('Y-m-d', strtotime('-5 day')),
        's' => 60, 'e' => 120, 'f' => 30.00, 'm' => null,
    ]);

// ----- travel permission: roles, assignments, sample requests -----
$pdo->prepare('INSERT INTO travel_staff (user_id) VALUES (?)')->execute([$uid['officer']]);
$pdo->prepare('INSERT INTO travel_delegates (user_id) VALUES (?)')->execute([$uid['director']]);
$pdo->prepare('INSERT INTO travel_assignments (user_id, reviewer_id, approver_id) VALUES (?, ?, ?)')
    ->execute([$uid['requester'], $uid['reviewer'], $uid['director']]);

$insertTravel = $pdo->prepare('INSERT INTO travel_requests
    (user_id, subject, destination, vehicle, skip_reviewer, reviewer_id, approver_id, status,
     clerk_id, clerk_comment, reviewer_comment, order_text, report_text, reported_at, decided_at)
    VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$insertTravel->execute([
    $uid['requester'], 'ประชุมจัดทำแผนปฏิบัติราชการประจำปี', 'ห้องประชุมสำนักงานเขตพื้นที่การศึกษา',
    'รถยนต์ส่วนบุคคล', $uid['reviewer'], $uid['director'], 'submitted',
    null, null, null, null, null, null, null,
]);
$pendingId = (int) $pdo->lastInsertId();
$addDates = $pdo->prepare('INSERT INTO travel_request_dates (request_id, travel_date) VALUES (?, ?)');
$addDates->execute([$pendingId, date('Y-m-d', strtotime('+7 days'))]);
$addDates->execute([$pendingId, date('Y-m-d', strtotime('+8 days'))]);

$insertTravel->execute([
    $uid['requester'], 'นิเทศติดตามการจัดการเรียนรู้ของโรงเรียนในสังกัด', 'โรงเรียนตัวอย่างวิทยา อ.เมือง',
    'รถตู้โดยสาร 01 (ฮค 1001 มค)', $uid['reviewer'], $uid['director'], 'approved',
    $uid['officer'], 'ตรวจสอบแล้ว เห็นควรอนุมัติ', 'เห็นชอบ', 'อนุมัติให้ไปราชการตามวันที่กำหนด',
    'นิเทศเรียบร้อย ครบทุกห้องเรียน', date('Y-m-d H:i:s', strtotime('-6 days')), date('Y-m-d H:i:s', strtotime('-14 days')),
]);
$approvedId = (int) $pdo->lastInsertId();
$addDates->execute([$approvedId, date('Y-m-d', strtotime('-7 days'))]);
$addDates->execute([$approvedId, date('Y-m-d', strtotime('-8 days'))]);

// ----- การลา: สิทธิ์ ผู้พิจารณา และคำขอตัวอย่าง -----
$pdo->prepare('INSERT INTO leave_staff (user_id) VALUES (?)')->execute([$uid['officer']]);
foreach (['director', 'deputy'] as $name) {
    $pdo->prepare('INSERT INTO leave_delegates (user_id) VALUES (?)')->execute([$uid[$name]]);
}
$assign = $pdo->prepare('INSERT INTO leave_assignments (user_id, reviewer_id, approver_id) VALUES (?, ?, ?)');
$assign->execute([$uid['requester'], $uid['reviewer'], $uid['director']]);
$assign->execute([$uid['reviewer'], $uid['deputy'], $uid['director']]);
$assign->execute([$uid['officer'], $uid['reviewer'], $uid['director']]);
$assign->execute([$uid['deputy'], null, $uid['director']]);
$pdo->prepare('INSERT INTO leave_school_approvers (user_id, school_name, approver_id) VALUES (?, ?, ?)')
    ->execute([$uid['school'], 'โรงเรียนตัวอย่างวิทยา', $uid['director']]);

$monday = static fn (string $when): string => date('Y-m-d', strtotime('monday ' . $when));
$insertLeave = $pdo->prepare('INSERT INTO leave_requests
    (user_id, leave_type, start_date, end_date, days, reason, reviewer_id, approver_id, status, checker_id, checker_comment, reviewer_comment, order_text, decided_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$logLeave = $pdo->prepare('INSERT INTO leave_request_logs (request_id, user_id, action) VALUES (?, ?, ?)');
$insertLeave->execute([
    $uid['requester'], 'sick', $monday('-3 weeks'), date('Y-m-d', strtotime($monday('-3 weeks') . ' +1 day')), 2, 'เป็นไข้หวัด',
    $uid['reviewer'], $uid['director'], 'approved', $uid['officer'], 'ตรวจสอบแล้ว', 'เห็นควรอนุญาต', 'อนุญาต', date('Y-m-d H:i:s', strtotime('-20 days')),
]);
$leaveId = (int) $pdo->lastInsertId();
foreach ([['requester', 'created'], ['officer', 'forwarded'], ['reviewer', 'forwarded'], ['director', 'approved']] as [$who, $action]) {
    $logLeave->execute([$leaveId, $uid[$who], $action]);
}
$insertLeave->execute([
    $uid['requester'], 'vacation', $monday('+3 weeks'), date('Y-m-d', strtotime($monday('+3 weeks') . ' +2 days')), 3, 'พักผ่อนประจำปี',
    $uid['reviewer'], $uid['director'], 'submitted', null, null, null, null, null,
]);
$logLeave->execute([(int) $pdo->lastInsertId(), $uid['requester'], 'created']);

// ----- จอง Zoom -----
$pdo->exec("INSERT INTO zoom_accounts (id, name) VALUES (1, 'Zoom สำนักงาน 1'), (2, 'Zoom สำนักงาน 2')");
$zoom = $pdo->prepare('INSERT INTO zoom_bookings (account_id, user_id, topic, purpose, organization, phone, line_id, booking_date, start_time, end_time, status, approved_by, join_url, meeting_id, passcode)
    VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$logZoom = $pdo->prepare('INSERT INTO zoom_booking_logs (booking_id, user_id, action) VALUES (?, ?, ?)');
$zoom->execute([$uid['requester'], 'ประชุมชี้แจงแนวทางการนิเทศ', 'ประชุม', 'กลุ่มอำนวยการ', '000-000-0000', 'demo-line', date('Y-m-d', strtotime('+2 days')), '08:30', '12:00', 'approved', $uid['officer'], 'https://zoom.us/j/00000000000', '00000000000', '000000']);
$approvedZoom = (int) $pdo->lastInsertId();
$logZoom->execute([$approvedZoom, $uid['requester'], 'created']);
$logZoom->execute([$approvedZoom, $uid['officer'], 'approved']);
$logZoom->execute([$approvedZoom, $uid['officer'], 'link_saved']);
$zoom->execute([$uid['school'], 'อบรมการใช้สื่อดิจิทัล', 'อบรม / สัมมนา', 'โรงเรียนตัวอย่างวิทยา', '000-000-0000', 'demo-line', date('Y-m-d', strtotime('+3 days')), '13:00', '16:30', 'pending', null, null, null, null]);
$logZoom->execute([(int) $pdo->lastInsertId(), $uid['school'], 'created']);

echo "Seeded rooms, users, vehicles, travel, leave and sample requests.\n";
echo "Login: officer / requester / reviewer / director / deputy / school — password Password123! (must be changed at first login)\n";
echo "officer = เจ้าหน้าที่ตรวจสอบ, reviewer = ผู้ให้ความเห็นชอบ, director = ผู้อนุมัติ\n";
