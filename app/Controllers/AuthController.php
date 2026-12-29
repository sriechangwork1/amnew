<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Services\ThaidService;
use Throwable;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        View::render('auth/login', [
            'error' => flash('error'),
            'old'   => Session::pull('_old', []),
            'thaid' => ThaidService::ready(),
        ], 'layouts/plain');
    }

    /** Send the browser to ThaID. */
    public function thaid(): void
    {
        if (!ThaidService::ready()) {
            abort(404);
        }
        $flow = ['state' => bin2hex(random_bytes(16)), 'nonce' => bin2hex(random_bytes(16)), 'at' => time()];
        Session::put('_thaid', $flow);
        header('Location: ' . (new ThaidService())->authorizeUrl($flow['state'], $flow['nonce']), true, 303);
        exit;
    }

    public function thaidCallback(): void
    {
        if (!ThaidService::ready()) {
            abort(404);
        }
        $flow = Session::pull('_thaid'); // one use only
        $query = static fn (string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
        if (!is_array($flow) || time() - $flow['at'] > 600 || !hash_equals($flow['state'], $query('state'))) {
            $this->loginFailed('การเข้าสู่ระบบด้วย ThaID หมดเวลา กรุณาลองใหม่');
        }
        if ($query('code') === '') {
            $this->loginFailed('ยกเลิกการเข้าสู่ระบบด้วย ThaID แล้ว');
        }
        try {
            $user = User::findByThaid(ThaidService::hashPid((new ThaidService())->pidFromCode($query('code'), $flow['nonce'])));
        } catch (Throwable $e) {
            error_log('[thaid] ' . $e::class . ': ' . $e->getMessage());
            $this->loginFailed('เข้าสู่ระบบด้วย ThaID ไม่สำเร็จ กรุณาลองใหม่หรือใช้ชื่อผู้ใช้และรหัสผ่าน');
        }
        if ($user === null || !$user->active) {
            $this->loginFailed('ThaID นี้ยังไม่ได้ผูกกับบัญชีที่ใช้งานได้ กรุณาติดต่อเจ้าหน้าที่ระบบ');
        }
        Auth::login($user, 'thaid');
        redirect('/dashboard');
    }

    private function loginFailed(string $message): never
    {
        Session::flash('error', $message);
        redirect('/login');
    }

    public function login(): void
    {
        $validator = Validator::make($_POST, [
            'username' => 'required|string|max:50|regex:/^[A-Za-z0-9._-]+$/',
            'password' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            $this->backWithErrors('/login', $validator->errors());
        }

        $username = mb_strtolower($this->input('username'));
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (LoginAttempt::blocked($username, $ip)) {
            Session::flash('error', 'พยายามเข้าสู่ระบบหลายครั้งเกินไป กรุณารอ ' . LoginAttempt::WINDOW_MINUTES . ' นาทีแล้วลองใหม่');
            redirect('/login');
        }
        $ok = Auth::attempt($username, (string) ($_POST['password'] ?? ''));
        if (!$ok) {
            LoginAttempt::record($username, $ip);
            // Generic message: do not reveal whether the username exists.
            Session::flash('error', 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
            redirect('/login');
        }
        LoginAttempt::clear($username, $ip);

        redirect('/dashboard');
    }

    public function showPassword(): void
    {
        $this->requirePassword();
        $this->view('auth/password', [
            'pageTitle' => 'เปลี่ยนรหัสผ่าน', 'forced' => Auth::mustChangePassword(), 'errors' => Session::pull('_errors', []),
        ]);
    }

    public function savePassword(): void
    {
        $this->requirePassword();
        $user = Auth::user();
        $field = static fn (string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
        $new = $field('new_password');
        $errors = [];
        if (!password_verify($field('current_password'), $user->passwordHash)) {
            $errors['current_password'] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
        }
        if (mb_strlen($new) < 10 || strlen($new) > 72) {
            $errors['new_password'] = 'รหัสผ่านใหม่ต้องมี 10 ถึง 72 ตัวอักษร';
        } elseif (password_verify($new, $user->passwordHash) || mb_stripos($new, $user->username) !== false) {
            $errors['new_password'] = 'รหัสผ่านใหม่ต้องไม่ซ้ำรหัสเดิมและไม่มีชื่อผู้ใช้';
        } elseif ($new !== $field('new_password_confirm')) {
            $errors['new_password_confirm'] = 'รหัสผ่านทั้งสองช่องไม่ตรงกัน';
        }
        if ($errors !== []) {
            Session::put('_errors', $errors); // never keep passwords in the session
            redirect('/password');
        }
        $user->changePassword($new);
        Session::regenerate();
        Auth::refresh();
        Session::flash('success', 'เปลี่ยนรหัสผ่านแล้ว');
        redirect('/dashboard');
    }

    /** Accounts that use ThaID only have no password to change. */
    private function requirePassword(): void
    {
        if (!Auth::user()->hasPassword()) {
            Session::flash('error', 'บัญชีนี้เข้าระบบด้วย ThaID เท่านั้น ไม่มีรหัสผ่านให้เปลี่ยน');
            redirect('/dashboard');
        }
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }
}
