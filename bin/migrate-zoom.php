<?php

declare(strict_types=1);

/** One-time upgrade: host key column for Zoom bookings. Safe to run again. */

use App\Core\Database;

require __DIR__ . '/bootstrap.php';

$pdo = Database::connection();
if ($pdo->query("SHOW COLUMNS FROM zoom_bookings LIKE 'host_key'")->fetch() === false) {
    $pdo->exec('ALTER TABLE zoom_bookings ADD COLUMN host_key VARCHAR(10) NULL AFTER is_auto');
    echo "host_key added\n";
} else {
    echo "nothing to do\n";
}
