<?php

declare(strict_types=1);

namespace App\Core;

final class Middleware
{
    public static function handle(string $name): void
    {
        match ($name) {
            'auth'    => match (true) {
                !Auth::check()                     => redirect('/login'),
                Auth::mustChangePassword()         => redirect('/password'),
                default                            => null,
            },
            // Logged in, even while a password change is still required.
            'auth_any' => Auth::check() ? null : redirect('/login'),
            'guest'   => Auth::check() ? redirect('/dashboard') : null,
            'officer' => Auth::isOfficer() ? null : abort(403, 'เฉพาะเจ้าหน้าที่ระบบเท่านั้น'),
            default   => throw new \RuntimeException("Unknown middleware: {$name}"),
        };
    }
}
