<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Booking;
use App\Models\BudgetYear;
use App\Models\LeaveAdmin;
use App\Models\LeaveRequest;
use App\Models\TravelRequest;
use App\Models\VehicleRequest;
use Throwable;

/**
 * Printed forms: form_pdf when a request is filed and again when it is decided, order_pdf when a
 * travel or leave request is approved. A failed PDF is logged and never blocks the request.
 */
final class FormService
{
    /** @param array<string, mixed> $req  LeaveRequest::find() */
    public function leave(array $req, ?int $userId): void
    {
        $this->guard(function () use ($req, $userId): void {
            $id = (int) $req['id'];
            $this->store('leave', $id, leave_no($id), 'form_pdf', $this->leaveForm($req), $userId);
            if ($req['status'] === 'approved') {
                $this->store('leave', $id, leave_no($id), 'order_pdf', $this->leaveOrder($req), $userId);
            }
        });
    }

    /** @param array<string, mixed> $req  TravelRequest::find() */
    public function travel(array $req, ?int $userId): void
    {
        $this->guard(function () use ($req, $userId): void {
            $id = (int) $req['id'];
            $dates = implode(', ', array_map(static fn (string $d): string => thai_date($d, true), TravelRequest::dates($id)));
            $rows = [
                'เรื่องไปราชการ' => $req['subject'], 'สถานที่' => $req['destination'],
                'วันไปราชการ' => $dates, 'พาหนะ' => $req['vehicle'] ?: '-',
            ];
            $this->store('travel', $id, travel_no($id), 'form_pdf', [
                'title' => 'แบบขออนุญาตไปราชการ', 'subject' => 'ขออนุญาตไปราชการ', 'to' => config('app.addressee'),
                'date' => $req['created_at'], 'paragraphs' => [$this->person($req) . ' ขออนุญาตไปราชการ ตามรายละเอียดดังนี้'],
                'rows' => $rows, 'logs' => TravelRequest::logs($id), 'status' => status_label($req['status']),
            ] + $this->signer($req), $userId);
            if ($req['status'] === 'approved') {
                $this->store('travel', $id, travel_no($id), 'order_pdf', [
                    'title' => 'คำสั่งอนุญาตให้ไปราชการ',
                    'paragraphs' => ['อนุญาตให้ ' . $this->name($req) . ' ไปราชการ ตามรายละเอียดดังนี้'],
                    'rows' => $rows, 'order' => $req['order_text'], 'decided_at' => $req['decided_at'],
                    'approver' => $req['approver_name'], 'approver_position' => $req['approver_position'] ?? '',
                ], $userId);
            }
        });
    }

    /** @param array<string, mixed> $req  VehicleRequest::find() */
    public function vehicle(array $req, ?int $userId): void
    {
        $this->guard(function () use ($req, $userId): void {
            $id = (int) $req['id'];
            $driver = match (true) {
                (bool) $req['self_drive']  => 'ผู้ขอขับรถด้วยตนเอง',
                (bool) $req['private_car'] => 'รถส่วนตัว ' . $req['private_plate'] . ' ผู้ขับ ' . $req['private_driver'],
                default                    => $req['driver_name'] ?? 'ยังไม่ได้กำหนด',
            };
            $this->store('vehicle', $id, request_no($id), 'form_pdf', [
                'title' => 'แบบขออนุญาตใช้รถราชการ', 'subject' => 'ขออนุญาตใช้รถราชการ', 'to' => config('app.addressee'),
                'date' => $req['created_at'], 'paragraphs' => [$this->person($req) . ' ขออนุญาตใช้รถราชการ ตามรายละเอียดดังนี้'],
                'rows' => [
                    'ยานพาหนะ' => $req['vehicle_name'] . ' (' . $req['vehicle_plate'] . ')', 'สถานที่' => $req['destination'],
                    'วัตถุประสงค์' => $req['purpose'], 'ตั้งแต่' => fmt_datetime($req['start_at']), 'ถึง' => fmt_datetime($req['end_at']),
                    'รวม' => VehicleRequest::duration($req['start_at'], $req['end_at']),
                    'ผู้โดยสาร' => $req['passengers'] . ' คน', 'ผู้ควบคุมรถ' => $req['controller_name'], 'พนักงานขับรถ' => $driver,
                ],
                'logs' => VehicleRequest::logs($id), 'status' => status_label($req['status']),
            ] + $this->signer($req), $userId);
        });
    }

    /** @param array<string, mixed> $req  Booking::find() */
    public function booking(array $req, ?int $userId): void
    {
        $this->guard(function () use ($req, $userId): void {
            $this->store('booking', $req['id'], booking_no($req['id']), 'form_pdf', [
                'title' => 'แบบขอใช้ห้องประชุม', 'subject' => 'ขอใช้ห้องประชุม', 'to' => config('app.addressee'),
                'date' => $req['created_at'], 'paragraphs' => [$this->person($req) . ' ขอใช้ห้องประชุม ตามรายละเอียดดังนี้'],
                'rows' => [
                    'ห้องประชุม' => $req['room_name'], 'วัตถุประสงค์' => $req['purpose'], 'วันที่' => thai_date($req['date'], true),
                    'เวลา' => fmt_time_range($req['start'], $req['end']), 'ผู้เข้าประชุม' => $req['attendees'] . ' คน',
                    'บริการเสริม' => $req['services'] === [] ? 'ไม่มี' : implode(', ', $req['services']),
                ],
                'logs' => Booking::logs($req['id']), 'status' => status_label($req['status']),
            ] + $this->signer($req), $userId);
        });
    }

    /** @return array<string, mixed> */
    public function leaveForm(array $req): array
    {
        $type = LeaveRequest::TYPES[$req['leave_type']];
        $range = 'ตั้งแต่วันที่ ' . thai_date($req['start_date'], true) . ' ถึงวันที่ ' . thai_date($req['end_date'], true)
            . ' มีกำหนด ' . fmt_days($req['days']) . ' วันทำการ';
        $data = [
            'date' => $req['created_at'], 'to' => config('app.addressee'), 'written_at' => $req['written_at'] ?? null,
            'logs' => LeaveRequest::logs((int) $req['id']), 'status' => LeaveRequest::statusLabel($req['status']),
        ] + $this->signer($req);

        if ($req['kind'] === 'cancel') {
            $leave = LeaveRequest::find((int) $req['ref_leave_id']);
            return $data + [
                'title' => 'แบบใบขอยกเลิกวันลา', 'subject' => 'ขอยกเลิกวันลา',
                'paragraphs' => [
                    'ตามที่ ' . $this->person($req) . ' ได้รับอนุญาตให้' . $type . ' ตามคำขอ ' . leave_no((int) $leave['id'])
                        . ' ตั้งแต่วันที่ ' . thai_date($leave['start_date'], true) . ' ถึงวันที่ ' . thai_date($leave['end_date'], true)
                        . ' มีกำหนด ' . fmt_days($leave['days']) . ' วันทำการ นั้น',
                    ($req['reason'] ? 'เนื่องจาก ' . $req['reason'] . ' ' : '') . 'จึงขอยกเลิกวันลา' . str_replace(' มีกำหนด ', ' จำนวน ', $range),
                ],
            ];
        }

        $year = BudgetYear::forDate($req['start_date']);
        $taken = LeaveRequest::takenByType((int) $req['user_id'], $year['start'], $year['end'], (int) $req['id']);
        $paragraphs = [$this->person($req) . ' ขออนุญาต' . $type . ($req['reason'] ? ' เนื่องจาก ' . $req['reason'] : '') . ' ' . $range];
        if ($req['last_leave_start'] && $req['last_leave_end']) {
            $paragraphs[] = 'ข้าพเจ้าได้ลาครั้งสุดท้ายตั้งแต่วันที่ ' . thai_date($req['last_leave_start'], true) . ' ถึงวันที่ ' . thai_date($req['last_leave_end'], true);
        }
        if ($req['leave_type'] === 'vacation') {
            $right = LeaveAdmin::entitlement((int) $req['user_id'], $year['year']);
            $paragraphs[] = 'มีวันลาพักผ่อนสะสม ' . fmt_days($right['carried']) . ' วันทำการ และประจำปีอีก ' . fmt_days($right['annual'])
                . ' วันทำการ รวมเป็น ' . fmt_days($right['carried'] + $right['annual']) . ' วันทำการ';
        }
        if ($req['address'] || $req['phone']) {
            $paragraphs[] = 'ในระหว่างลาจะติดต่อข้าพเจ้าได้ที่ ' . ($req['address'] ?: '-') . ' หมายเลขโทรศัพท์ ' . ($req['phone'] ?: '-');
        }
        if ($req['handover_name']) {
            $paragraphs[] = 'ผู้รับมอบงานระหว่างลา ' . $req['handover_name'] . ($req['handover_confirmed'] ? ' (รับมอบงานแล้ว)' : ' (ยังไม่ยืนยัน)');
        }
        $stats = [];
        foreach (LeaveRequest::TYPES as $key => $label) {
            $now = $key === $req['leave_type'] ? (float) $req['days'] : 0.0;
            $stats[] = [$label, fmt_days($taken[$key]), $now > 0 ? fmt_days($now) : '-', fmt_days($taken[$key] + $now)];
        }
        return $data + ['title' => 'แบบใบ' . $type, 'subject' => 'ขอ' . $type, 'paragraphs' => $paragraphs, 'stats' => $stats, 'stats_year' => $year['year']];
    }

    /** @return array<string, mixed> */
    private function leaveOrder(array $req): array
    {
        $cancel = $req['kind'] === 'cancel';
        return [
            'title' => $cancel ? 'คำสั่งอนุญาตให้ยกเลิกวันลา' : 'คำสั่งอนุญาตให้ลา',
            'paragraphs' => ['อนุญาตให้ ' . $this->name($req) . ($cancel ? ' ยกเลิกวันลา' : ' ลา') . ' ตามรายละเอียดดังนี้'],
            'rows' => [
                'ประเภทการลา' => LeaveRequest::TYPES[$req['leave_type']], 'ตั้งแต่วันที่' => thai_date($req['start_date'], true),
                'ถึงวันที่' => thai_date($req['end_date'], true), 'จำนวน' => fmt_days($req['days']) . ' วันทำการ',
            ] + ($cancel ? ['อ้างถึงคำขอ' => leave_no((int) $req['ref_leave_id'])] : []),
            'order' => $req['order_text'], 'decided_at' => $req['decided_at'],
            'approver' => $req['approver_name'], 'approver_position' => $req['approver_position'],
        ];
    }

    /** @param array<string, mixed> $data */
    private function store(string $module, int $id, string $no, string $kind, array $data, ?int $userId): void
    {
        $colors = ['booking' => 'rooms', 'vehicle' => 'vehicles', 'travel' => 'travel', 'leave' => 'leave'][$module];
        $pdf = PdfService::render($colors, $kind === 'order_pdf' ? 'pdf/order' : 'pdf/form', $data + ['no' => $no], "{$data['title']} {$no}");
        (new DocumentService())->attachGenerated($pdf, "{$data['title']} {$no}.pdf", $module, $id, $kind, $userId);
    }

    private function name(array $req): string
    {
        return $req['requester_name'] . (($req['requester_position'] ?? '') !== '' ? ' ตำแหน่ง ' . $req['requester_position'] : '')
            . ($req['requester_dept'] !== '' ? ' สังกัด ' . $req['requester_dept'] : '');
    }

    private function person(array $req): string
    {
        return 'ข้าพเจ้า ' . $this->name($req);
    }

    /** @return array{signer: string, signer_position: string} */
    private function signer(array $req): array
    {
        return ['signer' => (string) $req['requester_name'], 'signer_position' => (string) ($req['requester_position'] ?? '')];
    }

    private function guard(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            error_log('[forms] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }
}
