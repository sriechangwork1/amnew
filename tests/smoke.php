<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
App\Core\App::boot(dirname(__DIR__), console: true);

$failures = 0;

function check(string $name, bool $ok): void
{
    global $failures;
    $failures += $ok ? 0 : 1;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
}

function throws(callable $work): bool
{
    try {
        $work();
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}

function finish(): never
{
    global $failures;
    echo $failures === 0 ? "all passed\n" : "{$failures} failed\n";
    exit($failures === 0 ? 0 : 1);
}
