<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\User;
use App\Models\ZoomAccount;
use App\Models\ZoomBooking;
use RuntimeException;
use Throwable;

/** Rules for Zoom bookings. Each account holds one meeting at a time, and the system picks a free account. */
final class ZoomService
{
    public function __construct(private readonly ZoomApi $api = new ZoomApi(), private readonly MailService $mail = new MailService())
    {
    }

    /** @param array<string, mixed> $booking */
    public static function canView(array $booking, User $user): bool
    {
        return $user->role === 'officer' || (int) $booking['user_id'] === $user->id;
    }

    /** @param array<string, mixed> $booking */
    public static function canCancel(array $booking, User $user): bool
    {
        return self::canView($booking, $user) && in_array($booking['status'], ['pending', 'approved'], true) && !self::ended($booking);
    }

    /** @param array<string, mixed> $booking */
    public static function canAutoCreate(array $booking): bool
    {
        return ZoomApi::ready() && (string) $booking['host_email'] !== '';
    }

    /** @param array<string, mixed> $booking */
    public static function ended(array $booking): bool
    {
        return "{$booking['date']} {$booking['end']}" <= date('Y-m-d H:i');
    }

    /**
     * @param array{topic: string, purpose: string, organization: string, phone: string, line_id: string, date: string, start: string, end: string, account_id: int} $in  account_id 0 = the system picks
     * @return array{ok: bool, id?: int, error?: string}
     */
    public function create(array $in, User $user): array
    {
        return $this->transaction(static function () use ($in, $user): array {
            $free = array_column(ZoomAccount::free($in['date'], $in['start'], $in['end']), 'name', 'id');
            if ($free === []) {
                return ['ok' => false, 'error' => 'บัญชี Zoom ไม่ว่างในช่วงเวลานี้ กรุณาเลือกเวลาอื่น'];
            }
            $account = $in['account_id'] ?: array_key_first($free);
            if (!isset($free[$account])) {
                return ['ok' => false, 'field' => 'account_id', 'error' => 'บัญชีที่เลือกไม่ว่างในช่วงเวลานี้ บัญชีที่ว่าง: ' . implode(', ', $free)];
            }
            $id = ZoomBooking::insert([
                'account_id' => $account, 'user_id' => $user->id, 'topic' => $in['topic'], 'purpose' => $in['purpose'],
                'organization' => $in['organization'], 'phone' => $in['phone'], 'line_id' => $in['line_id'],
                'booking_date' => $in['date'], 'start_time' => $in['start'], 'end_time' => $in['end'],
            ]);
            ZoomBooking::log($id, $user->id, 'created');
            return ['ok' => true, 'id' => $id];
        });
    }

    /** Approval stands even when Zoom does not answer; "warning" then says why there is no link yet. @return array{ok: bool, error?: string, warning?: string} */
    public function approve(int $id, User $officer, ?string $remark): array
    {
        $booking = ZoomBooking::find($id);
        if ($booking === null || $booking['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'รายการนี้ได้รับการพิจารณาแล้ว'];
        }
        if (self::ended($booking)) {
            return ['ok' => false, 'error' => 'เลยเวลาประชุมแล้ว อนุมัติไม่ได้'];
        }
        $result = $this->transaction(static function () use ($booking, $id, $officer, $remark): array {
            // The account may have been switched off since the request was made.
            $free = array_column(ZoomAccount::free($booking['date'], $booking['start'], $booking['end'], $id), 'id');
            $account = in_array($booking['account_id'], $free, true) ? (int) $booking['account_id'] : ($free[0] ?? null);
            if ($account === null) {
                return ['ok' => false, 'error' => 'ไม่มีบัญชี Zoom ที่เปิดใช้งานและว่างในช่วงเวลานี้'];
            }
            if (!ZoomBooking::decide($id, 'approved', $officer->id, $remark, $account)) {
                return ['ok' => false, 'error' => 'รายการนี้ได้รับการพิจารณาแล้ว'];
            }
            ZoomBooking::log($id, $officer->id, 'approved', $remark);
            return ['ok' => true];
        });
        if (!$result['ok'] || !self::canAutoCreate(ZoomBooking::find($id))) {
            return $result;
        }
        $created = $this->createMeeting($id, $officer);
        return $created['ok'] ? $created : ['ok' => true, 'warning' => $created['error']];
    }

    /** @return array{ok: bool, error?: string} */
    public function reject(int $id, User $officer, ?string $remark): array
    {
        if ($remark === null) {
            return ['ok' => false, 'error' => 'กรุณาระบุเหตุผลในการไม่อนุมัติ'];
        }
        $booking = ZoomBooking::find($id);
        if ($booking === null || !ZoomBooking::decide($id, 'rejected', $officer->id, $remark, (int) $booking['account_id'])) {
            return ['ok' => false, 'error' => 'รายการนี้ได้รับการพิจารณาแล้ว'];
        }
        ZoomBooking::log($id, $officer->id, 'rejected', $remark);
        $this->mail->zoomRejected(ZoomBooking::find($id));
        return ['ok' => true];
    }

    /** @param array<string, mixed> $booking */
    public static function canMove(array $booking): bool
    {
        return in_array($booking['status'], ['pending', 'approved'], true) && $booking['join_url'] === null && !self::ended($booking);
    }

    /** The officer moves a booking to another free account. @return array{ok: bool, error?: string} */
    public function move(int $id, User $officer, int $accountId): array
    {
        if (!ZoomBooking::lockMeeting($id)) {
            return ['ok' => false, 'error' => 'มีผู้ดำเนินการกับรายการนี้อยู่ กรุณาลองอีกครั้ง'];
        }
        try {
            return $this->transaction(static function () use ($id, $officer, $accountId): array {
                $booking = ZoomBooking::find($id);
                if ($booking === null || !self::canMove($booking)) {
                    return ['ok' => false, 'error' => 'รายการนี้เปลี่ยนบัญชีไม่ได้แล้ว'];
                }
                $free = array_column(ZoomAccount::free($booking['date'], $booking['start'], $booking['end'], $id), 'name', 'id');
                if (!isset($free[$accountId]) || !ZoomBooking::moveTo($id, $accountId)) {
                    return ['ok' => false, 'error' => 'บัญชีที่เลือกไม่ว่างในช่วงเวลานี้'];
                }
                ZoomBooking::log($id, $officer->id, 'account_changed', $booking['account_name'] . ' → ' . $free[$accountId]);
                return ['ok' => true];
            });
        } finally {
            ZoomBooking::unlockMeeting($id);
        }
    }

    /** Create the meeting through the API. Safe to press again after a failure. @return array{ok: bool, error?: string, warning?: string} */
    public function createMeeting(int $id, User $officer): array
    {
        return $this->withMeeting($id, function (array $booking) use ($id, $officer): array {
            if ($booking['join_url'] !== null) {
                return ['ok' => false, 'error' => 'รายการนี้มีลิงก์แล้ว'];
            }
            if (!self::canAutoCreate($booking)) {
                return ['ok' => false, 'error' => 'ยังไม่ได้ตั้งค่า Zoom API หรืออีเมลโฮสต์ของบัญชีนี้'];
            }
            try {
                $meeting = $this->api->create($booking);
            } catch (RuntimeException $e) {
                ZoomBooking::log($id, $officer->id, 'link_failed', $e->getMessage());
                return ['ok' => false, 'error' => $e->getMessage()];
            }
            ZoomBooking::saveLink($id, $meeting['url'], $meeting['id'], $meeting['passcode'], true);
            ZoomBooking::log($id, $officer->id, 'link_created');
            $booking = ZoomBooking::find($id);
            if (self::hasHostKey($booking)) {
                try {
                    $this->assignHostKey($booking, $officer);
                } catch (RuntimeException $e) {
                    return ['ok' => true, 'warning' => 'สร้างห้องแล้ว แต่ยังไม่ได้ Host Key: ' . $e->getMessage()];
                }
            }
            return ['ok' => true];
        });
    }

    /** Meetings made by the system have a host key until they end. @param array<string, mixed> $booking */
    public static function hasHostKey(array $booking): bool
    {
        return config('zoom.host_key') && self::canAutoCreate($booking) && $booking['status'] === 'approved' && $booking['is_auto'] && !self::ended($booking);
    }

    /** Ask again when approval could not get a key; an officer may also replace a key that does not work. @return array{ok: bool, error?: string} */
    public function issueHostKey(int $id, User $user): array
    {
        $booking = ZoomBooking::find($id);
        if ($booking === null || !self::canView($booking, $user)) {
            return ['ok' => false, 'error' => 'ไม่พบรายการจอง'];
        }
        if (!self::hasHostKey($booking) || ($booking['host_key'] !== null && $user->role !== 'officer')) {
            return ['ok' => false, 'error' => 'ขอ Host Key ใหม่ไม่ได้ กรุณาแจ้งเจ้าหน้าที่'];
        }
        try {
            $this->assignHostKey($booking, $user, $booking['host_key'] !== null);
            return ['ok' => true];
        } catch (ZoomMeetingRunning $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (RuntimeException $e) {
            return ['ok' => false, 'error' => $user->role === 'officer' ? $e->getMessage() : 'ขอ Host Key ไม่สำเร็จ กรุณาลองอีกครั้งหรือแจ้งเจ้าหน้าที่'];
        }
    }

    /**
     * Zoom keeps one key per host and refuses to change it once a meeting has started. So the key is fixed at approval:
     * a fresh one when nobody else is waiting for this host, otherwise the key the others already hold.
     * @param array<string, mixed> $booking
     */
    private function assignHostKey(array $booking, User $user, bool $renew = false): void
    {
        $id = (int) $booking['id'];
        $email = (string) $booking['host_email'];
        if (!ZoomBooking::lockHost($email)) {
            throw new RuntimeException('ระบบกำลังตั้ง Host Key ของบัญชีนี้อยู่ กรุณาลองอีกครั้ง');
        }
        try {
            $key = $renew ? null : ZoomBooking::activeHostKey($email, $id);
            if ($key === null) {
                $key = (string) random_int(100000, 999999);
                try {
                    $this->api->setHostKey($email, $key);
                } catch (ZoomMeetingRunning $e) {
                    $key = ($renew ? null : ZoomBooking::lastHostKey($email)) ?? throw $e;
                }
            }
            ZoomBooking::saveHostKey($id, $key);
            if ($renew) {
                ZoomBooking::replaceHostKey($email, $key);
            }
            ZoomBooking::log($id, $user->id, 'host_key_issued');
        } catch (RuntimeException $e) {
            ZoomBooking::log($id, $user->id, 'host_key_failed', $e->getMessage());
            throw $e;
        } finally {
            ZoomBooking::unlockHost($email);
        }
    }

    /** The officer pastes a link made in Zoom. @return array{ok: bool, error?: string} */
    public function saveLink(int $id, User $officer, string $url, string $meetingId, string $passcode): array
    {
        $error = self::linkError($url);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }
        $meetingId = (string) preg_replace('/[\s-]+/', '', $meetingId);
        if ($meetingId === '' && preg_match('#^/[jw]/(\d+)#', (string) parse_url($url, PHP_URL_PATH), $m) === 1) {
            $meetingId = $m[1];
        }
        if (($meetingId !== '' && preg_match('/^\d{9,12}$/', $meetingId) !== 1) || mb_strlen($passcode) > 50) {
            return ['ok' => false, 'error' => 'Meeting ID ต้องเป็นตัวเลข 9–12 หลัก และรหัสผ่านไม่เกิน 50 ตัวอักษร'];
        }
        return $this->withMeeting($id, static function (array $booking) use ($id, $officer, $url, $meetingId, $passcode): array {
            if ($booking['is_auto']) {
                return ['ok' => false, 'error' => 'ห้องนี้ระบบสร้างให้แล้ว แก้ลิงก์เองไม่ได้'];
            }
            ZoomBooking::saveLink($id, $url, $meetingId ?: null, $passcode !== '' ? $passcode : null, false);
            ZoomBooking::log($id, $officer->id, 'link_saved');
            return ['ok' => true];
        });
    }

    /** Join links only: a start link (/s/ or zak=) would hand out the host's rights. */
    public static function linkError(string $url): ?string
    {
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        if (strlen($url) > 500 || filter_var($url, FILTER_VALIDATE_URL) === false || ($p['scheme'] ?? '') !== 'https' || isset($p['user'])
            || preg_match('/(^|\.)zoom\.(us|com)$/', $host) !== 1) {
            return 'ลิงก์ต้องขึ้นต้นด้วย https:// และเป็นของ zoom.us';
        }
        if (preg_match('#^/(j|w|my)/[^/]+#', $p['path'] ?? '') !== 1 || preg_match('/(^|&)zak=/i', $p['query'] ?? '') === 1) {
            return 'กรุณาใช้ลิงก์สำหรับเข้าร่วมประชุม (Join link) ไม่ใช่ลิงก์เริ่มประชุมของโฮสต์';
        }
        return null;
    }

    /** @return array{ok: bool, error?: string, warning?: string} */
    public function cancel(int $id, User $user): array
    {
        $booking = ZoomBooking::find($id);
        if ($booking === null || !self::canView($booking, $user)) {
            return ['ok' => false, 'error' => 'ไม่พบรายการจอง'];
        }
        if (!ZoomBooking::lockMeeting($id)) {
            return ['ok' => false, 'error' => 'ระบบกำลังสร้างห้อง Zoom อยู่ กรุณาลองอีกครั้ง'];
        }
        try {
            $booking = ZoomBooking::find($id); // the link may have arrived just before the lock
            if (!self::canCancel($booking, $user) || !ZoomBooking::cancel($id)) {
                return ['ok' => false, 'error' => 'รายการนี้ยกเลิกไม่ได้แล้ว'];
            }
            ZoomBooking::log($id, $user->id, 'cancelled');
            $result = ['ok' => true];
            if ($booking['is_auto']) {
                try {
                    $this->api->delete((string) $booking['meeting_id']);
                } catch (RuntimeException $e) {
                    ZoomBooking::log($id, $user->id, 'delete_failed', $e->getMessage());
                    $result['warning'] = 'ยกเลิกแล้ว แต่ลบห้องใน Zoom ไม่สำเร็จ เจ้าหน้าที่ต้องลบในบัญชี Zoom เอง';
                }
            }
        } finally {
            ZoomBooking::unlockMeeting($id);
        }
        if ((int) $booking['user_id'] !== $user->id) {
            $this->mail->zoomCancelled($booking);
        }
        return $result;
    }

    /** Run $work on an approved, unfinished booking while holding its lock, then mail the link. @return array{ok: bool, error?: string, warning?: string} */
    private function withMeeting(int $id, callable $work): array
    {
        if (!ZoomBooking::lockMeeting($id)) {
            return ['ok' => false, 'error' => 'มีผู้ดำเนินการกับรายการนี้อยู่ กรุณาลองอีกครั้ง'];
        }
        try {
            $booking = ZoomBooking::find($id);
            if ($booking === null || $booking['status'] !== 'approved' || self::ended($booking)) {
                return ['ok' => false, 'error' => 'ใส่ลิงก์ได้เฉพาะรายการที่อนุมัติแล้วและยังไม่เลยเวลาประชุม'];
            }
            $result = $work($booking);
        } finally {
            ZoomBooking::unlockMeeting($id);
        }
        if ($result['ok']) {
            $this->mail->zoomReady(ZoomBooking::find($id));
        }
        return $result;
    }

    /** @param callable(): array{ok: bool} $work */
    private function transaction(callable $work): array
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            ZoomAccount::lockAll();
            $result = $work();
            $result['ok'] ? $pdo->commit() : $pdo->rollBack();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
