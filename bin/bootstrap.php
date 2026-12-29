<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/vendor/autoload.php';
App\Core\App::boot(dirname(__DIR__), console: true);

/** Exit quietly when another copy of this job is still running. */
function single_instance(string $name): void
{
    global $lockHandle;
    $lockHandle = fopen(sys_get_temp_dir() . '/amnew-' . md5(__DIR__) . '-' . $name . '.lock', 'c');
    if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
        fwrite(STDERR, "{$name}: already running\n");
        exit(0);
    }
}
