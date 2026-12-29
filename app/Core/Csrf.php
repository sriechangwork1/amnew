<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::KEY];
    }

    public static function verify(?string $submitted): bool
    {
        $expected = $_SESSION[self::KEY] ?? '';
        return $expected !== '' && $submitted !== null && hash_equals($expected, $submitted);
    }
}
