<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\User;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

/** Outgoing email. A failed email is logged and never breaks the approval workflow. */
final class MailService
{
    /** @param array<string, mixed> $booking */
    public function bookingDecided(array $booking): void
    {
        $this->decided(
            $booking,
            'การใช้' . $booking['room_name'],
            'คำขอใช้' . e($booking['room_name']) . ' เมื่อวันที่ ' . e(thai_date($booking['date'], true))
                . ' เวลา ' . e(fmt_time_range($booking['start'], $booking['end'])),
        );
    }

    /** @param array<string, mixed> $req */
    public function vehicleDecided(array $req): void
    {
        $this->decided(
            $req,
            'คำขอใช้ยานพาหนะ',
            'คำขอใช้ยานพาหนะ ' . e(request_no((int) $req['id'])) . ' (' . e($req['vehicle_name']) . ') ไปยัง '
                . e($req['destination']) . ' ช่วงวันที่ ' . e(fmt_datetime($req['start_at'])) . ' ถึง ' . e(fmt_datetime($req['end_at'])),
        );
    }

    /** @param array<string, mixed> $req */
    public function travelDecided(array $req): void
    {
        $this->decided(
            $req,
            'ขออนุญาตไปราชการ',
            'คำขอขออนุญาตไปราชการเรื่อง ' . e($req['subject']) . ' ณ ' . e($req['destination']),
        );
    }

    /** @param array<string, mixed> $req */
    public function leaveDecided(array $req): void
    {
        $title = LeaveRequest::title($req);
        $this->decided(
            $req,
            $title,
            'คำขอ' . e($title) . ' ' . e(leave_no((int) $req['id'])) . ' ตั้งแต่วันที่ ' . e(thai_date($req['start_date'], true))
                . ' ถึงวันที่ ' . e(thai_date($req['end_date'], true)) . ' (' . e(fmt_days($req['days'])) . ' วันทำการ)',
        );
    }

    /** @param array<string, mixed> $b */
    public function zoomReady(array $b): void
    {
        $this->send(
            (string) ($b['requester_email'] ?? ''),
            (string) $b['requester_name'],
            'ลิงก์ประชุม Zoom: ' . $b['topic'],
            '<p>เรียนคุณ' . e($b['requester_name']) . '</p><p>' . self::zoomSentence($b) . ' ได้รับการ<strong>อนุมัติ</strong>แล้ว</p>'
                . '<p>ลิงก์: <a href="' . e($b['join_url']) . '">' . e($b['join_url']) . '</a></p>'
                . ($b['meeting_id'] ? '<p>Meeting ID: ' . e($b['meeting_id']) . '</p>' : '')
                . ($b['passcode'] ? '<p>รหัสผ่าน: ' . e($b['passcode']) . '</p>' : '')
                . (ZoomService::hasHostKey($b) ? '<p>เลข Host Key สำหรับเป็นโฮสต์ ดูได้ที่ <a href="' . e(url('/zoom/' . $b['id'])) . '">หน้ารายละเอียดการจอง</a></p>' : '')
                . ($b['remark'] ? '<p>หมายเหตุ: ' . e($b['remark']) . '</p>' : ''),
        );
    }

    /** @param array<string, mixed> $b */
    public function zoomRejected(array $b): void
    {
        $this->decided($b, 'การจอง Zoom', self::zoomSentence($b));
    }

    /** @param array<string, mixed> $b */
    public function zoomCancelled(array $b): void
    {
        $this->send((string) ($b['requester_email'] ?? ''), (string) $b['requester_name'], 'ยกเลิกการจอง Zoom: ' . $b['topic'],
            '<p>เรียนคุณ' . e($b['requester_name']) . '</p><p>' . self::zoomSentence($b) . ' ถูกยกเลิกโดยเจ้าหน้าที่ ลิงก์เดิมไม่ควรใช้ต่อ</p>');
    }

    /** @param array<string, mixed> $b */
    private static function zoomSentence(array $b): string
    {
        return 'การจอง Zoom เรื่อง ' . e($b['topic']) . ' วันที่ ' . e(thai_date($b['date'], true)) . ' เวลา ' . e(fmt_time_range($b['start'], $b['end']));
    }

    /**
     * Tell the people who act next. Off unless MAIL_NOTIFY_STAGES=true.
     * @param int[] $userIds
     */
    public function stageWaiting(string $no, string $title, string $path, array $userIds): void
    {
        if (!config('mail.notify_stages')) {
            return;
        }
        foreach (array_unique($userIds) as $id) {
            $user = User::find($id);
            if ($user !== null && $user->active) {
                $this->send(
                    $user->email,
                    $user->fullName,
                    "มีคำขอรอพิจารณา: {$title} {$no}",
                    '<p>เรียนคุณ' . e($user->fullName) . '</p><p>คำขอ' . e($title) . ' ' . e($no) . ' รอการพิจารณาของคุณ</p>'
                        . '<p><a href="' . e(url($path)) . '">เปิดดูคำขอ</a></p>',
                );
            }
        }
    }

    /** @param array<string, mixed> $doc */
    public function documentSyncFailed(array $doc, string $no): void
    {
        foreach (User::officerContacts() as $officer) {
            $this->send(
                (string) $officer['email'],
                (string) $officer['full_name'],
                'ส่งเอกสารขึ้น Google Drive ไม่สำเร็จ',
                '<p>เอกสารหมายเลข ' . (int) $doc['id'] . ' ของคำขอ ' . e($no) . ' ส่งขึ้น Google Drive ไม่สำเร็จครบจำนวนครั้งที่กำหนด'
                    . ' ไฟล์ยังอยู่ในเครื่องแม่ข่าย หลังแก้ไขแล้วให้รัน <code>php bin/sync-documents.php --retry-failed</code></p>',
            );
        }
    }

    /** Final result to the requester. $sentence must already be escaped. @param array<string, mixed> $req */
    private function decided(array $req, string $title, string $sentence): void
    {
        $statusText = $req['status'] === 'approved' ? 'อนุมัติ' : 'ไม่อนุมัติ';
        $this->send(
            (string) ($req['requester_email'] ?? ''),
            (string) $req['requester_name'],
            "ผลการพิจารณา{$title} ({$statusText})",
            '<p>เรียนคุณ' . e($req['requester_name']) . '</p>'
                . '<p>' . $sentence . ' ได้รับการ<strong>' . $statusText . '</strong>แล้ว</p>'
                . ($req['remark'] ? '<p>หมายเหตุ: ' . e($req['remark']) . '</p>' : ''),
        );
    }

    private function send(string $to, string $name, string $subject, string $body): void
    {
        if ($to === '') {
            return; // no email on record
        }
        $cfg = config('mail');
        $body .= '<p>— ' . e(config('app.office')) . '</p>';
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Timeout = 10;
            $mail->Host = $cfg['host'];
            $mail->Port = $cfg['port'];
            $mail->SMTPAuth = $cfg['username'] !== '';
            $mail->Username = $cfg['username'];
            $mail->Password = $cfg['password'];
            $mail->SMTPSecure = match ($cfg['encryption']) {
                'ssl'   => PHPMailer::ENCRYPTION_SMTPS,
                'none'  => '',
                default => PHPMailer::ENCRYPTION_STARTTLS,
            };
            $mail->SMTPAutoTLS = $cfg['encryption'] !== 'none';
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($cfg['from'], $cfg['from_name']);
            $mail->addAddress($to, $name);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->AltBody = html_entity_decode(strip_tags(str_replace('</p>', "</p>\n", $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $mail->send();
        } catch (MailException $e) {
            error_log('[mail] ' . $e->getMessage());
        }
    }
}
