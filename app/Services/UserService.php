<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\User;
use PDOException;
use Throwable;

/** Rules for managing accounts. Accounts are deactivated, never deleted: requests and logs refer to them. */
final class UserService
{
    /**
     * Create ($id = null) or change an account.
     * @param array<string, string> $data  username, full_name, department, position, email, role, pid
     * @param array{active: bool, password: bool, unlink: bool} $flags
     * @return array{ok: bool, errors?: array<string, string>, id?: int, password?: ?string}
     */
    public function save(?int $id, array $data, array $flags, User $actor): array
    {
        return $this->transaction(function () use ($id, $data, $flags, $actor): array {
            User::lockOfficers();
            $target = $id === null ? null : User::find($id);
            $errors = [];
            $pid = preg_replace('/[\s-]/', '', $data['pid']) ?? '';
            $hash = $flags['unlink'] ? null : $target?->thaidHash;
            $last4 = $flags['unlink'] ? null : $target?->thaidLast4;

            $sameName = User::findByUsername($data['username']);
            if ($sameName !== null && $sameName->id !== $id) {
                $errors['username'] = 'มีชื่อผู้ใช้นี้แล้ว';
            }
            if ($pid !== '') {
                if (!ThaidService::validPid($pid)) {
                    $errors['pid'] = 'เลขประจำตัวประชาชนไม่ถูกต้อง';
                } elseif (!ThaidService::canStorePid()) {
                    $errors['pid'] = 'ยังไม่ได้ตั้งค่า THAID_PID_KEY ในไฟล์ .env';
                } else {
                    [$hash, $last4] = [ThaidService::hashPid($pid), substr($pid, -4)];
                    $owner = User::findByThaid($hash);
                    if ($owner !== null && $owner->id !== $id) {
                        $errors['pid'] = "เลขนี้ผูกกับบัญชี {$owner->username} แล้ว";
                    }
                }
            }
            if (!$flags['password'] && ($hash === null || !ThaidService::ready())) {
                $errors['password_login'] = $hash === null
                    ? 'ต้องผูก ThaID ก่อน จึงจะปิดการเข้าด้วยรหัสผ่านได้'
                    : 'ระบบยังไม่เปิดใช้ ThaID จึงยังปิดการเข้าด้วยรหัสผ่านไม่ได้';
            }
            if ($target?->id === $actor->id && (!$flags['active'] || $data['role'] !== 'officer')) {
                $errors['role'] = 'ปิดใช้งานหรือลดสิทธิ์บัญชีของตนเองไม่ได้';
            }
            if (!User::isActiveOfficer($actor->id)) {
                $errors['role'] = 'คุณไม่มีสิทธิ์จัดการผู้ใช้แล้ว';
            }
            if ($errors !== []) {
                return ['ok' => false, 'errors' => $errors];
            }

            $row = [
                'username' => $data['username'], 'full_name' => $data['full_name'], 'department' => $data['department'],
                'position' => $data['position'], 'email' => $data['email'] === '' ? null : $data['email'], 'role' => $data['role'],
                'is_active' => (int) $flags['active'], 'thaid_hash' => $hash, 'thaid_last4' => $last4,
            ];
            $password = null;
            if (!$flags['password']) {
                $row += ['password_hash' => '', 'must_change_password' => 0];
            } elseif ($target === null || !$target->hasPassword()) {
                $password = self::temporaryPassword();
                $row += ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'must_change_password' => 1];
            }

            if ($target === null) {
                $id = User::create($row);
                User::log($id, $actor->id, 'created');
            } else {
                $changed = User::updateAccount($target->id, $row);
                if ($changed !== []) {
                    User::log($target->id, $actor->id, 'updated', implode(',', $changed));
                }
            }
            return ['ok' => true, 'id' => $id, 'password' => $password];
        });
    }

    /** @return array{ok: bool, error?: string, password?: string} */
    public function resetPassword(int $id, User $actor): array
    {
        return $this->transaction(function () use ($id, $actor): array {
            $target = User::find($id);
            if ($target === null || !$target->hasPassword()) {
                return ['ok' => false, 'error' => 'บัญชีนี้ไม่ได้ใช้รหัสผ่าน'];
            }
            if ($target->id === $actor->id) {
                return ['ok' => false, 'error' => 'เปลี่ยนรหัสผ่านของตนเองที่เมนูเปลี่ยนรหัสผ่าน'];
            }
            $password = self::temporaryPassword();
            User::updateAccount($id, ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'must_change_password' => 1]);
            User::log($id, $actor->id, 'password_reset');
            return ['ok' => true, 'password' => $password];
        });
    }

    /** Readable when copied by hand: no 0/O or 1/l/I. */
    private static function temporaryPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 12; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $out;
    }

    /** @param callable(): array<string, mixed> $work @return array<string, mixed> */
    private function transaction(callable $work): array
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $result = $work();
            $result['ok'] ? $pdo->commit() : $pdo->rollBack();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            if ($e instanceof PDOException && $e->getCode() === '23000') {
                return ['ok' => false, 'errors' => ['username' => 'ชื่อผู้ใช้หรือเลขประจำตัวประชาชนซ้ำกับบัญชีอื่น'], 'error' => 'ข้อมูลซ้ำกับบัญชีอื่น'];
            }
            throw $e;
        }
    }
}
