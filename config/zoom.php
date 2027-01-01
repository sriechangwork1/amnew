<?php

declare(strict_types=1);

// จอง Zoom: ถ้าไม่เปิด API เจ้าหน้าที่วางลิงก์เองได้ตามปกติ
return [
    'enabled'       => filter_var($_ENV['ZOOM_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'account_id'    => $_ENV['ZOOM_ACCOUNT_ID'] ?? '',
    'client_id'     => $_ENV['ZOOM_CLIENT_ID'] ?? '',
    'client_secret' => $_ENV['ZOOM_CLIENT_SECRET'] ?? '',
    // true = ผู้เข้าประชุมรอจนกว่าโฮสต์จะรับเข้า, false = เริ่มประชุมได้โดยไม่ต้องมีโฮสต์
    'waiting_room'  => filter_var($_ENV['ZOOM_WAITING_ROOM'] ?? false, FILTER_VALIDATE_BOOLEAN),
    // ออก host key ให้ผู้จองตอนอนุมัติ แอปต้องมี scope user:update:user:admin
    'host_key'      => filter_var($_ENV['ZOOM_HOST_KEY'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'oauth_url'     => rtrim(($_ENV['ZOOM_OAUTH_URL'] ?? '') ?: 'https://zoom.us', '/'),
    'api_url'       => rtrim(($_ENV['ZOOM_API_URL'] ?? '') ?: 'https://api.zoom.us/v2', '/'),
    // ตัวเลือก "ใช้ Zoom สำหรับ" แก้ไขได้ คำขอเดิมไม่เปลี่ยนตาม
    'purposes'      => ['ประชุม', 'อบรม / สัมมนา', 'นิเทศ ติดตาม และประเมินผล', 'สอบสัมภาษณ์ / คัดเลือก', 'จัดการเรียนการสอน', 'อื่นๆ'],
    // เวลาที่เลือกได้เมื่อกำหนดเวลาเอง (ชั่วโมง)
    'hours'         => [7, 21],
];
