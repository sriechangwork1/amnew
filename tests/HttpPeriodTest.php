<?php

declare(strict_types=1);

namespace Tests;

use App\Models\VehicleRequest;

/** Half-day bookings of rooms and vehicles, and the colours shared by screen and PDF. */
final class HttpPeriodTest extends HttpTestCase
{
    public function testRoomByHalfDay(): void
    {
        $this->db->exec("INSERT INTO rooms (id, name, capacity) VALUES (1, 'ห้องทดสอบ', 20)");
        $c = $this->login('requester');
        $book = fn (string $period, array $more = []): string => basename($this->send($c, '/bookings', $more + ['room_id' => 1, 'date' => '2030-01-07', 'purpose' => 'ประชุมทดสอบ', 'attendees' => 5, 'period' => $period, 'start' => '09:00', 'end' => '16:00'])->getHeaderLine('Location'));
        self::assertSame('bookings', $book('morning'));
        self::assertSame('bookings', $book('afternoon'), 'the other half is still free');
        self::assertSame('create', $book('morning'));
        self::assertSame('create', $book('full'));
        self::assertSame('create', $book('custom'));
        self::assertSame('bookings', $book('custom', ['start' => '12:00', 'end' => '13:00']));
        self::assertSame('bookings', $book('full', ['date' => '2030-01-08']));
        $rows = $this->db->query('SELECT start_time, end_time FROM bookings ORDER BY id')->fetchAll(\PDO::FETCH_NUM);
        self::assertSame([['08:30:00', '12:00:00'], ['13:00:00', '16:30:00'], ['12:00:00', '13:00:00'], ['08:30:00', '16:30:00']], $rows);
        self::assertStringContainsString('08.30–12.00 น. (ครึ่งวันเช้า)', (string) $c->get('/bookings')->getBody());
    }

    public function testVehicleByHalfDay(): void
    {
        $this->db->exec("INSERT INTO vehicle_types (id, name) VALUES (1, 'รถตู้')");
        $this->db->exec("INSERT INTO vehicles (id, type_id, name, plate, seats) VALUES (1, 1, 'รถทดสอบ', 'กก 0000', 10)");
        $c = $this->login('requester');
        $form = ['vehicle_id' => 1, 'destination' => 'โรงเรียนทดสอบ', 'purpose' => 'นิเทศ', 'start_date' => '2030-01-07', 'end_date' => '2030-01-09', 'start_time' => '', 'end_time' => '', 'controller_name' => 'ผู้คุมรถ', 'fuel_source' => 'none'];
        $ask = fn (string $period, array $more = []): string => basename($this->send($c, '/vehicles/requests', $more + ['period' => $period] + $form)->getHeaderLine('Location'));
        $morning = (int) $ask('morning');
        $afternoon = (int) $ask('afternoon');
        self::assertSame(['2030-01-07 08:30:00', '2030-01-07 12:00:00'], [VehicleRequest::find($morning)['start_at'], VehicleRequest::find($morning)['end_at']]);
        self::assertSame(['2030-01-07 13:00:00', '2030-01-07 16:30:00'], [VehicleRequest::find($afternoon)['start_at'], VehicleRequest::find($afternoon)['end_at']]);
        self::assertSame('create', $ask('morning'), 'already taken');
        self::assertSame('create', $ask('custom'), 'custom needs times');
        $days = (int) $ask('full', ['start_date' => '2030-01-08']);
        self::assertSame(['2030-01-08 08:30:00', '2030-01-09 16:30:00'], [VehicleRequest::find($days)['start_at'], VehicleRequest::find($days)['end_at']]);
        self::assertStringContainsString('<dt>รวม</dt><dd>ครึ่งวันเช้า</dd>', (string) $c->get("/vehicles/requests/{$morning}")->getBody());
        self::assertStringContainsString('<dt>รวม</dt><dd>2 วัน</dd>', (string) $c->get("/vehicles/requests/{$days}")->getBody());
        self::assertSame(3, (int) $this->value("SELECT COUNT(*) FROM documents WHERE module = 'vehicle' AND kind = 'form_pdf'"));
    }

    public function testPdfColoursMatchTheScreen(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        foreach (config('modules') as $key => $module) {
            [$main, $dark, $soft] = $module['colors'];
            self::assertMatchesRegularExpression("/\\[data-module=\"{$key}\"\\]\\s*\\{ --accent: {$main}; --accent-dark: {$dark}; --accent-soft: {$soft};/", $css, $key);
        }
    }
}
