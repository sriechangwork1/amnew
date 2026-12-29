<?php

declare(strict_types=1);

return [
    'name'        => $_ENV['APP_NAME'] ?? 'ระบบงานสำนักงาน',
    'env'         => $_ENV['APP_ENV'] ?? 'production',
    'debug'       => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'url'         => rtrim($_ENV['APP_URL'] ?? '', '/'),
    'timezone'    => $_ENV['APP_TIMEZONE'] ?? 'Asia/Bangkok',
    'session'     => [
        'name'     => $_ENV['SESSION_NAME'] ?? 'room_booking_sid',
        'lifetime' => (int) ($_ENV['SESSION_LIFETIME'] ?? 7200),
    ],
    // เดือนเริ่มปีงบประมาณ ใช้เมื่อยังไม่มีปีนั้นในตาราง budget_years
    'budget_year_start_month' => max(1, min(12, (int) ($_ENV['BUDGET_YEAR_START_MONTH'] ?? 10))),
    'addressee'   => 'ผู้อำนวยการสำนักงานเขตพื้นที่การศึกษามัธยมศึกษามหาสารคาม',
    'office'      => 'สำนักงานเขตพื้นที่การศึกษามัธยมศึกษามหาสารคาม',
];
