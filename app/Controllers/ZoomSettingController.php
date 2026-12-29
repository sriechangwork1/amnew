<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\ZoomAccount;
use App\Services\ZoomApi;
use RuntimeException;

/** Zoom accounts and the state of the API connection (officers only). */
final class ZoomSettingController extends Controller
{
    public function index(): void
    {
        $this->view('zoom/settings', [
            'pageTitle' => 'ตั้งค่า Zoom', 'accounts' => ZoomAccount::all(), 'ready' => ZoomApi::ready(),
            'old' => Session::pull('_old', []), 'errors' => Session::pull('_errors', []),
        ]);
    }

    /** Add an account, or change one when "id" is sent. */
    public function save(): void
    {
        $id = (int) $this->input('id', '0');
        if ($id !== 0 && ZoomAccount::find($id) === null) {
            abort(404);
        }
        $name = $this->input('name');
        $email = $this->input('host_email');
        $errors = Validator::make($_POST, ['name' => 'required|string|max:100', 'host_email' => 'string|max:190'])->errors();
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['host_email'] = 'รูปแบบอีเมลไม่ถูกต้อง';
        }
        if (!isset($errors['name']) && ZoomAccount::nameTaken($name, $id)) {
            $errors['name'] = 'มีชื่อนี้แล้ว';
        }
        if ($errors !== []) {
            $this->backWithErrors('/zoom/settings', $errors);
        }
        ZoomAccount::save($id, $name, $email !== '' ? $email : null);
        Session::flash('success', 'บันทึกบัญชี Zoom แล้ว');
        redirect('/zoom/settings');
    }

    public function toggle(string $id): void
    {
        if (ZoomAccount::find((int) $id) === null) {
            abort(404);
        }
        ZoomAccount::toggle((int) $id);
        Session::flash('success', 'อัปเดตสถานะบัญชี Zoom แล้ว');
        redirect('/zoom/settings');
    }

    public function test(): void
    {
        try {
            if (!ZoomApi::ready()) {
                throw new RuntimeException('ยังตั้งค่า ZOOM_* ใน .env ไม่ครบ');
            }
            (new ZoomApi())->token();
            Session::flash('success', 'เชื่อมต่อ Zoom ได้ (ยังไม่ได้ตรวจสิทธิ์สร้างห้อง)');
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        redirect('/zoom/settings');
    }
}
