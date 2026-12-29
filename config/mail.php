<?php

declare(strict_types=1);

return [
    'host'       => $_ENV['MAIL_HOST'] ?? 'localhost',
    'port'       => (int) ($_ENV['MAIL_PORT'] ?? 587),
    'username'   => $_ENV['MAIL_USERNAME'] ?? '',
    'password'   => $_ENV['MAIL_PASSWORD'] ?? '',
    'encryption' => $_ENV['MAIL_ENCRYPTION'] ?? 'tls',
    'from'       => $_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@localhost',
    'from_name'  => $_ENV['MAIL_FROM_NAME'] ?? 'ระบบงานสำนักงาน',
    'notify_stages' => filter_var($_ENV['MAIL_NOTIFY_STAGES'] ?? false, FILTER_VALIDATE_BOOLEAN),
];
