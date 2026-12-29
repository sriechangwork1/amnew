<?php

declare(strict_types=1);

return [
    // drive = ส่งขึ้น Google Drive (พักไฟล์ในเครื่องก่อนเสมอ), local = เก็บในเครื่องอย่างเดียว
    'storage'      => ($_ENV['DOCUMENT_STORAGE'] ?? 'local') === 'drive'
        && filter_var($_ENV['GOOGLE_DRIVE_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'drive' : 'local',
    'credentials'  => $_ENV['GOOGLE_SERVICE_ACCOUNT_JSON'] ?? '',
    'root_folder'  => $_ENV['GOOGLE_DRIVE_ROOT_FOLDER_ID'] ?? '',
    'impersonate'  => $_ENV['GOOGLE_DRIVE_IMPERSONATE'] ?? '',
    'max_mb'       => max(1, (int) ($_ENV['DOCUMENT_MAX_MB'] ?? 5)),
    'local_dir'    => $_ENV['DOCUMENT_LOCAL_DIR'] ?? dirname(__DIR__) . '/storage/documents',
    'max_attempts' => 5,
];
