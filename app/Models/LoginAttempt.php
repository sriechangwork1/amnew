<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** Failed logins, used to slow down password guessing. */
final class LoginAttempt extends Model
{
    public const WINDOW_MINUTES = 15;
    private const PER_USER = 5;
    private const PER_IP = 50;

    public static function blocked(string $username, string $ip): bool
    {
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);
        $user = self::fetchOne(
            'SELECT COUNT(*) AS c FROM login_attempts WHERE username = :u AND ip = :i AND attempted_at > :s',
            ['u' => $username, 'i' => $ip, 's' => $since],
        );
        // The office may share one public IP, so the per-IP limit is much higher.
        $all = self::fetchOne('SELECT COUNT(*) AS c FROM login_attempts WHERE ip = :i AND attempted_at > :s', ['i' => $ip, 's' => $since]);
        return (int) $user['c'] >= self::PER_USER || (int) $all['c'] >= self::PER_IP;
    }

    public static function record(string $username, string $ip): void
    {
        self::db()->prepare('INSERT INTO login_attempts (username, ip, attempted_at) VALUES (:u, :i, :t)')
            ->execute(['u' => $username, 'i' => $ip, 't' => date('Y-m-d H:i:s')]);
        self::db()->prepare('DELETE FROM login_attempts WHERE attempted_at < :s')->execute(['s' => date('Y-m-d H:i:s', time() - 86400)]);
    }

    public static function clear(string $username, string $ip): void
    {
        self::db()->prepare('DELETE FROM login_attempts WHERE username = :u AND ip = :i')->execute(['u' => $username, 'i' => $ip]);
    }
}
