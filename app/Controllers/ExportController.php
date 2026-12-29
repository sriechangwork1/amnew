<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Booking;
use App\Models\VehiclePermission;
use App\Models\VehicleReport;
use App\Services\PdfService;
use App\Services\SheetService;

final class ExportController extends Controller
{
    private const BOOKING_HEADERS = ['วันที่', 'เวลาเริ่ม', 'เวลาสิ้นสุด', 'ห้องประชุม', 'วัตถุประสงค์', 'ผู้เข้าประชุม', 'บริการเสริม', 'ผู้จอง', 'หน่วยงาน', 'สถานะ', 'หมายเหตุ'];
    private const VEHICLE_HEADERS = ['วันที่รายงาน', 'คำขอ', 'ยานพาหนะ', 'ทะเบียน', 'สถานที่', 'ผู้ขอ', 'ผู้ขับ', 'ไมล์เริ่ม', 'ไมล์สิ้นสุด', 'ระยะทาง (กม.)', 'น้ำมันคงเหลือ (ลิตร)', 'หมายเหตุ'];

    public function excel(): void
    {
        SheetService::download('การจองห้องประชุม', self::BOOKING_HEADERS, $this->bookingRows(), 'room-bookings-' . date('Ymd') . '.xlsx');
    }

    public function pdf(): void
    {
        PdfService::download('rooms', 'pdf/table', [
            'title' => 'รายงานการจองห้องประชุม', 'subtitle' => $this->rangeLabel(), 'headers' => self::BOOKING_HEADERS, 'rows' => $this->bookingRows(),
        ], 'รายงานการจองห้องประชุม', 'room-bookings-' . date('Ymd') . '.pdf');
    }

    public function vehicleExcel(): void
    {
        SheetService::download('ทะเบียนการใช้รถ', self::VEHICLE_HEADERS, $this->vehicleRows(), 'vehicle-reports-' . date('Ymd') . '.xlsx');
    }

    public function vehiclePdf(): void
    {
        PdfService::download('vehicles', 'pdf/table', [
            'title' => 'ทะเบียนการใช้รถราชการ', 'subtitle' => $this->rangeLabel(), 'headers' => self::VEHICLE_HEADERS, 'rows' => $this->vehicleRows(),
        ], 'ทะเบียนการใช้รถราชการ', 'vehicle-reports-' . date('Ymd') . '.pdf');
    }

    /** @return array<int, array<int, mixed>> */
    private function bookingRows(): array
    {
        [$from, $to] = $this->range();
        return array_map(static fn (array $r): array => [
            thai_date($r['date']), $r['start'], $r['end'], $r['room_name'], $r['purpose'], $r['attendees'],
            implode(', ', $r['services']), $r['requester_name'], $r['requester_dept'], status_label($r['status']), (string) $r['remark'],
        ], Booking::list(['date_from' => $from, 'date_to' => $to], null));
    }

    /** @return array<int, array<int, mixed>> */
    private function vehicleRows(): array
    {
        if (!VehiclePermission::isStaff(Auth::user())) {
            abort(403, 'เฉพาะผู้ดูแลงานยานพาหนะ');
        }
        [$from, $to] = $this->range();
        return array_map(static fn (array $r): array => [
            thai_date($r['report_date']), request_no((int) $r['request_id']), $r['vehicle_name'], $r['vehicle_plate'], $r['destination'],
            $r['requester_name'], $r['driver_name'] ?? 'ขับด้วยตนเอง/รถส่วนตัว', (int) $r['odometer_start'], (int) $r['odometer_end'],
            (int) $r['odometer_end'] - (int) $r['odometer_start'], (float) $r['fuel_remaining'], (string) $r['remark'],
        ], VehicleReport::between($from, $to));
    }

    private function rangeLabel(): string
    {
        [$from, $to] = $this->range();
        return 'ช่วงวันที่ ' . ($from ? thai_date($from, true) : 'ทั้งหมด') . ' ถึง ' . ($to ? thai_date($to, true) : 'ปัจจุบัน');
    }

    /** @return array{0: ?string, 1: ?string} */
    private function range(): array
    {
        return [$this->dateOrNull($_GET['from'] ?? null), $this->dateOrNull($_GET['to'] ?? null)];
    }
}
