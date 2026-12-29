<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Booking;
use App\Models\TravelRequest;
use App\Models\VehicleRequest;
use App\Services\BookingService;
use App\Services\TravelService;
use App\Services\VehicleService;

/** The modules that existed before leave: rooms, vehicles, travel. */
final class WorkflowTest extends DatabaseTestCase
{
    public function testRoomBooking(): void
    {
        $this->db->exec("INSERT INTO rooms (id, name, capacity) VALUES (1, 'ห้องทดสอบ', 10)");
        $book = fn (string $start, string $end, int $people = 5): array => (new BookingService())->create([
            'room_id' => 1, 'date' => '2027-02-01', 'start' => $start, 'end' => $end, 'purpose' => 'ประชุม', 'attendees' => $people, 'services' => ['ไมค์ลอย'],
        ], $this->u['requester']);
        $s = new BookingService();
        $a = $book('09:00', '10:00');
        $this->assertOk($a);
        $this->assertRefused($book('09:30', '10:30'), 'ซ้ำ');
        $this->assertRefused($book('13:00', '14:00', 11), 'ความจุ');
        $b = $book('10:00', '11:00');
        $this->assertOk($b);
        $this->assertRefused($s->decide($a['id'], 'reject', $this->u['officer'], null), 'เหตุผล');
        $this->assertOk($s->decide($a['id'], 'reject', $this->u['officer'], 'ปิดปรับปรุง'));
        $this->assertSame('rejected', Booking::find($a['id'])['status']);
        $this->assertOk($book('09:00', '10:00'));
        $this->assertOk($s->decide($b['id'], 'approve', $this->u['officer'], null));
        $this->assertRefused($s->cancel($b['id'], $this->u['requester']), 'รออนุมัติ');
    }

    public function testVehicleChainAndReport(): void
    {
        $this->db->exec("INSERT INTO vehicle_types (id, name) VALUES (1, 'รถตู้')");
        $this->db->exec("INSERT INTO vehicles (id, type_id, name, plate, seats) VALUES (1, 1, 'รถทดสอบ', 'ทด 1', 5)");
        $this->db->exec("INSERT INTO drivers (id, full_name) VALUES (1, 'คนขับทดสอบ')");
        $s = new VehicleService();
        $ask = fn (string $day): array => $s->create([
            'vehicle_id' => 1, 'destination' => 'โรงเรียน', 'purpose' => 'นิเทศ', 'start_at' => "{$day} 08:00:00", 'end_at' => "{$day} 16:00:00",
            'passengers' => 2, 'controller_name' => 'ผู้คุมรถ', 'fuel_source' => 'none', 'fuel_activity' => null, 'fuel_amount' => null,
            'self_drive' => false, 'private_car' => false, 'private_plate' => null, 'private_driver' => null, 'attachment' => null,
        ], $this->u['requester']);
        $id = $ask('2027-02-01')['id'];
        $this->assertRefused($ask('2027-02-01'), 'ถูกขอใช้');
        $this->assertRefused($s->decide($id, 'approve', $this->u['officer'], null, null), 'พนักงานขับรถ');
        $this->assertRefused($s->decide($id, 'approve', $this->u['director'], null, 1), 'ผู้ที่มีสิทธิ์');
        $this->assertRefused($s->decide($id, 'reject', $this->u['officer'], null, null), 'เหตุผล');
        $this->assertOk($s->decide($id, 'approve', $this->u['officer'], null, 1));
        $this->assertOk($s->decide($id, 'approve', $this->u['reviewer'], null, null));
        $this->assertOk($s->decide($id, 'approve', $this->u['director'], null, null));
        $this->assertSame('approved', VehicleRequest::find($id)['status']);

        $report = ['request_id' => $id, 'report_date' => '2027-02-01', 'odometer_start' => 100, 'odometer_end' => 90, 'fuel_remaining' => '20.50', 'remark' => null, 'photos' => []];
        $this->assertRefused($s->report($report, $this->u['requester']), 'เลขไมล์');
        $this->assertRefused($s->report(['odometer_end' => 150] + $report, $this->u['other']), 'ไม่มีสิทธิ์');
        $photo = ['mime' => 'image/png', 'name' => 'ไมล์.png'] + $this->pdfFile();
        $this->assertOk($s->report(['odometer_end' => 150, 'photos' => [$photo]] + $report, $this->u['requester']));
        $this->assertRefused($s->report(['odometer_end' => 150] + $report, $this->u['requester']), 'มีรายงาน');
        $this->assertSame(1, (int) $this->value("SELECT COUNT(*) FROM documents WHERE kind = 'odometer_photo'"));
    }

    private function travel(bool $skip = false): int
    {
        $r = (new TravelService())->create([
            'subject' => 'ประชุม', 'destination' => 'กรุงเทพฯ', 'vehicle' => null, 'skip_reviewer' => $skip, 'approver_override' => null,
            'dates' => ['2027-02-01', '2027-02-03'], 'attachment' => $this->pdfFile('หนังสือเชิญ.pdf'),
        ], $this->u['requester']);
        $this->assertOk($r);
        return $r['id'];
    }

    public function testTravelChain(): void
    {
        $s = new TravelService();
        $id = $this->travel();
        $this->assertRefused($s->decide($id, 'approve', $this->u['requester'], null), 'ของตนเอง');
        $this->assertRefused($s->decide($id, 'approve', $this->u['reviewer'], null), 'ผู้ที่มีสิทธิ์');
        $this->assertRefused($s->report($id, 'ผล', $this->u['requester']), 'อนุมัติแล้ว');
        foreach (['officer', 'reviewer', 'director'] as $who) {
            $this->assertOk($s->decide($id, 'approve', $this->u[$who], 'เห็นชอบ'));
        }
        $this->assertOk($s->report($id, 'เรียบร้อย', $this->u['requester']));
        $this->assertCount(1, TravelRequest::onDate('2027-02-03'));
        $this->assertCount(0, TravelRequest::onDate('2027-02-02'));
        $this->assertSame(1, TravelRequest::countOnDate('2027-02-03'));
        $kinds = $this->db->query("SELECT kind FROM documents WHERE module = 'travel' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame(['attachment', 'form_pdf', 'form_pdf', 'order_pdf'], $kinds);
    }

    public function testTravelSkipRejectAndStaleDecision(): void
    {
        $s = new TravelService();
        $id = $this->travel(true);
        $this->assertOk($s->decide($id, 'approve', $this->u['officer'], null));
        $this->assertSame('reviewed', TravelRequest::find($id)['status']);
        $this->assertFalse(TravelRequest::update($id, 'submitted', 'clerk_checked', [], false), 'a stale step changes nothing');
        $this->assertRefused($s->decide($id, 'reject', $this->u['director'], null), 'เหตุผล');
        $this->assertOk($s->decide($id, 'reject', $this->u['director'], 'งบไม่พอ'));
        $this->assertRefused($s->cancel($id, $this->u['requester']), 'ตรวจสอบ');
    }
}
