<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\User;

final class Auth
{
    private const SESSION_KEY = '_auth_user_id';
    private const METHOD_KEY = '_auth_method';
    private const STAMP_KEY = '_auth_stamp';
    private static ?User $cached = null;

    public static function attempt(string $username, string $password): bool
    {
        $user = User::findByUsername($username);

        // Always run password_verify to keep timing similar for unknown users.
        $hash = $user?->passwordHash ?: '$2y$12$ZN9M0oUxCpihVTmS9VM/gOTgt9KAXX27aTYCiobI88QRDg.2S.aEi';
        $valid = password_verify($password, $hash);

        if ($user === null || !$user->hasPassword() || !$valid || !$user->active) {
            return false;
        }

        if (password_needs_rehash($user->passwordHash, PASSWORD_DEFAULT)) {
            $user->updatePassword($password);
        }
        self::login($user, 'password');
        return true;
    }

    /** Start a session for a user whose identity has already been verified. @param 'password'|'thaid' $method */
    public static function login(User $user, string $method): void
    {
        Session::regenerate();
        Session::put(self::SESSION_KEY, $user->id);
        Session::put(self::METHOD_KEY, $method);
        $user->recordLogin($method);
        self::refresh();
    }

    /** Keep this session alive after the user's own credentials changed (all their other sessions end). */
    public static function refresh(): void
    {
        self::$cached = User::find((int) Session::get(self::SESSION_KEY));
        Session::put(self::STAMP_KEY, self::$cached?->credentialStamp());
    }

    /** The initial password must be replaced, but only by someone who logged in with it. */
    public static function mustChangePassword(): bool
    {
        return self::user()?->mustChangePassword === true && Session::get(self::METHOD_KEY) !== 'thaid';
    }

    public static function logout(): void
    {
        self::$cached = null;
        Session::invalidate();
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function user(): ?User
    {
        if (self::$cached !== null) {
            return self::$cached;
        }
        $id = Session::get(self::SESSION_KEY);
        if (!is_int($id)) {
            return null;
        }
        $user = User::find($id);
        if ($user === null || !$user->active || !hash_equals($user->credentialStamp(), (string) Session::get(self::STAMP_KEY))) {
            Session::invalidate();
            return null;
        }
        return self::$cached = $user;
    }

    public static function isOfficer(): bool
    {
        return self::user()?->role === 'officer';
    }
}
