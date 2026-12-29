<?php

declare(strict_types=1);

// ค่าที่หน่วยงานยังต้องยืนยัน (แผนหมวด 7.4, 7.5) จึงแยกเป็นค่าตั้งทั้งหมด
$workdays = (int) ($_ENV['LEAVE_MAX_WORKDAYS'] ?? 60);
$calendar = (int) ($_ENV['LEAVE_MAX_CALENDAR_DAYS'] ?? 120);

return [
    'limits' => [
        'default'   => ['workdays' => $workdays, 'calendar' => $calendar],
        'maternity' => [
            'workdays' => (int) ($_ENV['LEAVE_MATERNITY_MAX_WORKDAYS'] ?? $workdays),
            'calendar' => (int) ($_ENV['LEAVE_MATERNITY_MAX_CALENDAR_DAYS'] ?? $calendar),
        ],
    ],
    'vacation_carried' => (float) ($_ENV['LEAVE_VACATION_CARRIED_DEFAULT'] ?? 10),
    'vacation_annual'  => (float) ($_ENV['LEAVE_VACATION_ANNUAL_DEFAULT'] ?? 10),
];
