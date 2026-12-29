<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\User;
use App\Services\ThaidService;
use App\Services\UserService;

/** Accounts: only for system officers. */
final class UserController extends Controller
{
    public function index(): void
    {
        $this->view('settings/users', ['pageTitle' => 'ผู้ใช้งาน', 'users' => User::accounts()]);
    }

    public function create(): void
    {
        $this->form(null);
    }

    public function edit(string $id): void
    {
        $this->form(User::find((int) $id) ?? abort(404));
    }

    public function store(): void
    {
        $this->save(null, '/settings/users/create');
    }

    public function update(string $id): void
    {
        $user = User::find((int) $id) ?? abort(404);
        $this->save($user->id, "/settings/users/{$user->id}/edit");
    }

    public function resetPassword(string $id): void
    {
        $user = User::find((int) $id) ?? abort(404);
        $result = (new UserService())->resetPassword($user->id, Auth::user());
        if ($result['ok']) {
            Session::put('_temporary_password', $result['password']);
            Session::flash('success', 'ออกรหัสผ่านชั่วคราวแล้ว');
        } else {
            Session::flash('error', $result['error']);
        }
        redirect("/settings/users/{$user->id}/edit");
    }

    private function form(?User $user): void
    {
        $this->view('settings/user_form', [
            'pageTitle' => $user === null ? 'เพิ่มผู้ใช้งาน' : 'แก้ไขผู้ใช้งาน',
            'user' => $user, 'departments' => User::departments(), 'thaidReady' => ThaidService::ready(), 'isSelf' => $user?->id === Auth::user()->id,
            'logs' => $user === null ? [] : User::logs($user->id), 'duties' => $user === null ? 0 : User::approverFor($user->id),
            'temporaryPassword' => $user === null ? null : Session::pull('_temporary_password'),
            'old' => Session::pull('_old', []), 'errors' => Session::pull('_errors', []),
        ]);
    }

    private function save(?int $id, string $back): void
    {
        $_POST['username'] = mb_strtolower($this->input('username'));
        $validator = Validator::make($_POST, [
            'username' => 'required|string|max:50|regex:/^[a-z0-9._-]+$/', 'full_name' => 'required|string|max:150',
            'department' => 'required|string|max:150', 'position' => 'string|max:150', 'email' => 'string|max:150', 'role' => 'required|in:requester,officer', 'pid' => 'string|max:20',
        ]);
        $errors = $validator->errors();
        $email = $this->input('email');
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'รูปแบบอีเมลไม่ถูกต้อง';
        }
        $result = [];
        if ($errors === []) {
            $data = [];
            foreach (['username', 'full_name', 'department', 'position', 'email', 'role', 'pid'] as $key) {
                $data[$key] = $this->input($key);
            }
            $result = (new UserService())->save($id, $data, [
                'active' => isset($_POST['is_active']), 'password' => isset($_POST['password_login']), 'unlink' => isset($_POST['unlink_thaid']),
            ], Auth::user());
            $errors = $result['errors'] ?? [];
        }
        if ($errors !== []) {
            unset($_POST['pid']); // the national ID is never kept in the session
            $this->backWithErrors($back, $errors);
        }
        if ($id === Auth::user()->id) {
            Auth::refresh();
        }
        if ($result['password'] !== null) {
            Session::put('_temporary_password', $result['password']);
        }
        Session::flash('success', 'บันทึกผู้ใช้งานแล้ว');
        redirect("/settings/users/{$result['id']}/edit");
    }
}
