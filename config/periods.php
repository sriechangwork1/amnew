<?php

declare(strict_types=1);

// ช่วงเวลาสำเร็จรูปในฟอร์มจองห้องประชุมและขอใช้รถ เวลาต้องลงตัวทุก 30 นาที ระหว่าง 08:00 ถึง 17:00
$range = static function (string $key, string $default): array {
    $value = (string) ($_ENV[$key] ?? '');
    $ok = preg_match('/^(\d\d:[03]0)-(\d\d:[03]0)$/', $value, $m) === 1 && $m[1] >= '08:00' && $m[1] < $m[2] && $m[2] <= '17:00';
    return explode('-', $ok ? $value : $default);
};

return [
    'morning'   => ['label' => 'ครึ่งวันเช้า',  'icon' => 'fa-solid fa-mug-hot',     'half' => true,  'time' => $range('PERIOD_MORNING', '08:30-12:00')],
    'afternoon' => ['label' => 'ครึ่งวันบ่าย', 'icon' => 'fa-solid fa-cloud-sun',   'half' => true,  'time' => $range('PERIOD_AFTERNOON', '13:00-16:30')],
    'full'      => ['label' => 'เต็มวัน',     'icon' => 'fa-solid fa-sun',         'half' => false, 'time' => $range('PERIOD_FULL', '08:30-16:30')],
];
