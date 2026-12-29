<?php

declare(strict_types=1);

/** Add the account columns (ThaID, last login) to a database made before they existed. Safe to run again. Run schema.sql first. */

use App\Core\Database;

require __DIR__ . '/bootstrap.php';

$pdo = Database::connection();
$existing = $pdo->query("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users'")->fetchAll(PDO::FETCH_COLUMN);
$columns = [
    'thaid_hash'        => 'CHAR(64) NULL UNIQUE',
    'thaid_last4'       => 'CHAR(4) NULL',
    'last_login_at'     => 'DATETIME NULL',
    'last_login_method' => "ENUM('password','thaid') NULL",
];
foreach ($columns as $name => $type) {
    if (!in_array($name, $existing, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN {$name} {$type}");
        echo "added users.{$name}\n";
    }
}
echo "users: up to date\n";
