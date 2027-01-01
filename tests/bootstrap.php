<?php

declare(strict_types=1);

/** Tests run on their own database (name must contain "_test"), recreated from schema.sql every run. */

require dirname(__DIR__) . '/vendor/autoload.php';

$name = getenv('TEST_DB') ?: 'room_booking_test';
if (preg_match('/^\w*_test\w*$/', $name) !== 1) {
    exit("TEST_DB must contain _test\n");
}
$work = sys_get_temp_dir() . '/amnew-' . $name;
@mkdir($work, 0700, true);
$settings = [
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'true', 'DB_DATABASE' => $name, 'DOCUMENT_LOCAL_DIR' => $work . '/documents',
    'DOCUMENT_STORAGE' => 'local', 'GOOGLE_DRIVE_ENABLED' => 'false', 'BUDGET_YEAR_START_MONTH' => '10',
    'MAIL_HOST' => '127.0.0.1', 'MAIL_PORT' => getenv('TEST_MAIL_PORT') ?: '1', 'MAIL_ENCRYPTION' => 'none', 'MAIL_USERNAME' => '', 'MAIL_NOTIFY_STAGES' => 'false',
    'LEAVE_MAX_WORKDAYS' => '60', 'LEAVE_MAX_CALENDAR_DAYS' => '120', 'LEAVE_MATERNITY_MAX_WORKDAYS' => '60', 'LEAVE_MATERNITY_MAX_CALENDAR_DAYS' => '120',
    'PERIOD_MORNING' => '08:30-12:00', 'PERIOD_AFTERNOON' => '13:00-16:30', 'PERIOD_FULL' => '08:30-16:30',
    'THAID_ENABLED' => 'true', 'THAID_CLIENT_ID' => 'test-client', 'THAID_CLIENT_SECRET' => 'test-secret', 'THAID_REDIRECT_URI' => '', 'THAID_PID_KEY' => str_repeat('k', 32),
    'ZOOM_ENABLED' => 'false', 'ZOOM_ACCOUNT_ID' => 'test-account', 'ZOOM_CLIENT_ID' => 'test-client', 'ZOOM_CLIENT_SECRET' => 'test-secret', 'ZOOM_WAITING_ROOM' => 'false', 'ZOOM_HOST_KEY' => 'false',
    'LEAVE_VACATION_CARRIED_DEFAULT' => '10', 'LEAVE_VACATION_ANNUAL_DEFAULT' => '10',
];
foreach ($settings as $key => $value) {
    $_ENV[$key] = $value; // Dotenv never overrides values that are already set
}
App\Core\App::boot(dirname(__DIR__), console: true);
ini_set('error_log', $work . '/app.log');

$cfg = config('database');
$pdo = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4", $cfg['username'], $cfg['password']);
$pdo->exec("DROP DATABASE IF EXISTS `{$name}`");
$pdo->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$name}`");
$schema = preg_replace('/^(CREATE DATABASE|USE) .*$/m', '', (string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
foreach (preg_split('/;\s*$/m', (string) $schema) as $sql) {
    if (trim((string) preg_replace('/^--.*$/m', '', $sql)) !== '') {
        $pdo->exec($sql);
    }
}
register_shutdown_function(static function () use ($pdo, $name): void {
    if (getenv('TEST_KEEP') === false) {
        $pdo->exec("DROP DATABASE IF EXISTS `{$name}`");
    }
});
