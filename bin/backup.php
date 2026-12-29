<?php

declare(strict_types=1);

/**
 * Daily backup of the database and of the files kept on this server.
 *   php bin/backup.php            writes storage/backups/db-*.sql.gz and documents-*.tar.gz
 * BACKUP_DIR, BACKUP_KEEP_DAYS and MYSQLDUMP can be set in .env. Copy the result to another machine as well.
 */

require __DIR__ . '/bootstrap.php';
single_instance('backup');
umask(0077);

$root = dirname(__DIR__);
$dir = rtrim(($_ENV['BACKUP_DIR'] ?? '') ?: $root . '/storage/backups', '/');
$keep = max(1, (int) ($_ENV['BACKUP_KEEP_DAYS'] ?? 30));
$dump = ($_ENV['MYSQLDUMP'] ?? '') ?: (is_executable('/Applications/XAMPP/xamppfiles/bin/mysqldump') ? '/Applications/XAMPP/xamppfiles/bin/mysqldump' : 'mysqldump');
if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
    fwrite(STDERR, "cannot create {$dir}\n");
    exit(1);
}

/** @param list<string> $command */
function run_or_fail(array $command): void
{
    $process = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException(basename($command[0]) . ' failed');
    }
}

$db = config('database');
$stamp = date('Ymd-His');
$sql = "{$dir}/.db-{$stamp}.sql";
$options = tempnam(sys_get_temp_dir(), 'amnew'); // 0600; keeps the password out of the process list
$quote = static fn (string $v): string => '"' . addcslashes($v, "\\\"") . '"';

try {
    file_put_contents($options, "[client]\nhost={$quote($db['host'])}\nport={$db['port']}\nuser={$quote($db['username'])}\npassword={$quote($db['password'])}\n");
    run_or_fail([$dump, "--defaults-extra-file={$options}", '--single-transaction', '--quick', '--routines', '--triggers', '--default-character-set=utf8mb4', "--result-file={$sql}", $db['database']]);
    if (!str_contains((string) file_get_contents($sql, false, null, max(0, (int) filesize($sql) - 200)), 'Dump completed')) {
        throw new RuntimeException('dump is incomplete');
    }
    run_or_fail(['gzip', '-f', $sql]);
    rename("{$sql}.gz", "{$dir}/db-{$stamp}.sql.gz");

    $folders = array_values(array_filter(['documents', 'uploads'], static fn (string $f): bool => is_dir("{$root}/storage/{$f}")));
    if ($folders !== []) {
        run_or_fail(['tar', '-czf', "{$dir}/.documents-{$stamp}.tar.gz", '-C', "{$root}/storage", ...$folders]);
        rename("{$dir}/.documents-{$stamp}.tar.gz", "{$dir}/documents-{$stamp}.tar.gz");
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'backup: ' . $e->getMessage() . "\n");
    error_log('[backup] ' . $e->getMessage());
    exit(1);
} finally {
    foreach ([$options, $sql, "{$sql}.gz", "{$dir}/.documents-{$stamp}.tar.gz"] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
}

// Old copies go only after today's backup succeeded.
foreach (glob("{$dir}/{db,documents}-*.gz", GLOB_BRACE) ?: [] as $file) {
    if (preg_match('/^(db|documents)-\d{8}-\d{6}\.(sql|tar)\.gz$/', basename($file)) === 1 && filemtime($file) < time() - $keep * 86400) {
        unlink($file);
    }
}
echo date('c') . " backup {$stamp} ok\n";
