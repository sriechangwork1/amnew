<?php

declare(strict_types=1);

// ระบบย่อย ไอคอน และสี [หลัก, เข้ม, อ่อน] สำหรับ PDF
// สีบนหน้าจออยู่ใน public/assets/css/app.css ([data-module="..."]) ถ้าเปลี่ยนต้องแก้ทั้งสองที่ (มีชุดทดสอบตรวจให้ตรงกัน)
return [
    'home'     => ['name' => 'หน้าหลัก',           'icon' => 'fa-solid fa-house',           'paths' => [], 'colors' => ['#0b7a75', '#075551', '#d5f4ef']],
    'rooms'    => ['name' => 'จองห้องประชุม',      'icon' => 'fa-solid fa-people-roof',     'paths' => ['/bookings', '/rooms'], 'colors' => ['#1d6fd8', '#124a94', '#dfecff']],
    'zoom'     => ['name' => 'จอง Zoom',           'icon' => 'fa-solid fa-video',           'paths' => ['/zoom'], 'colors' => ['#4b7d10', '#345a08', '#eaf6d6']],
    'vehicles' => ['name' => 'ยานพาหนะ',          'icon' => 'fa-solid fa-van-shuttle',     'paths' => ['/vehicles'], 'colors' => ['#c2500a', '#8a3705', '#ffe9d6']],
    'travel'   => ['name' => 'ขออนุญาตไปราชการ',  'icon' => 'fa-solid fa-plane-departure', 'paths' => ['/travel'], 'colors' => ['#7a3fd1', '#532694', '#eee4ff']],
    'leave'    => ['name' => 'ขอลาออนไลน์',        'icon' => 'fa-solid fa-umbrella-beach',  'paths' => ['/leave'], 'colors' => ['#c9286b', '#8f1649', '#ffe2ee']],
    'system'   => ['name' => 'ตั้งค่าระบบ',          'icon' => 'fa-solid fa-sliders',         'paths' => ['/settings'], 'colors' => ['#475569', '#2b3647', '#e6ebf2']],
];
