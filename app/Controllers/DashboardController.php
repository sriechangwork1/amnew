<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Booking;
use App\Models\LeaveAdmin;
use App\Models\LeaveRequest;
use App\Models\PendingWork;
use App\Models\Room;
use App\Models\TravelAdmin;
use App\Models\TravelRequest;
use App\Models\Vehicle;
use App\Models\VehicleReport;
use App\Models\VehicleRequest;
use App\Services\LeaveService;

final class DashboardController extends Controller
{
    private const DAY_MINUTES = 9 * 60; // 08.00–17.00

    public function index(): void
    {
        $today = date('Y-m-d');
        $counts = Booking::countByStatus();

        $rooms = Room::all();
        $activeRooms = array_values(array_filter($rooms, static fn (array $r): bool => $r['active']));

        // Trend: approved bookings per day for the last 14 days
        $from = date('Y-m-d', strtotime('-13 days'));
        $perDay = Booking::approvedPerDay($from, $today);
        $trend = ['labels' => [], 'values' => []];
        for ($i = 0; $i < 14; $i++) {
            $day = date('Y-m-d', strtotime($from . " +{$i} days"));
            $trend['labels'][] = substr($day, 5);
            $trend['values'][] = $perDay[$day] ?? 0;
        }

        // Usage by room, last 30 days
        $usage = Booking::usagePerRoom(date('Y-m-d', strtotime('-29 days')), $today);
        $roomUsage = [
            'labels' => array_column($usage, 'name'),
            'values' => array_column($usage, 'total'),
        ];

        // Utilization today = booked minutes / available minutes across active rooms
        $todayMinutes = 0;
        foreach (Booking::forDay($today) as $b) {
            if ($b['status'] === 'approved') {
                $todayMinutes += (int) ((strtotime($b['end']) - strtotime($b['start'])) / 60);
            }
        }
        $available = max(1, count($activeRooms) * self::DAY_MINUTES);
        $utilization = (int) round($todayMinutes / $available * 100);

        $this->view('dashboard/index', [
            'pageTitle' => 'แดชบอร์ด',
            'user'        => Auth::user(),
            'isOfficer'   => Auth::isOfficer(),
            'counts'      => $counts,
            'utilization' => min(100, $utilization),
            'freeRooms'   => count($activeRooms) - count(array_unique(array_column(
                array_filter(Booking::forDay($today), static fn (array $b): bool => $b['status'] === 'approved'),
                'room_id',
            ))),
            'activeRooms' => count($activeRooms),
            'upcoming'    => Booking::upcomingApproved(6),
            'vehicle'     => [
                'open'     => VehicleRequest::openCount(),
                'busy'     => VehicleRequest::busyVehicleCountNow(),
                'total'    => count(Vehicle::all(true)),
                'km'       => VehicleReport::kmBetween(date('Y-m-01'), $today),
                'trips'    => VehicleRequest::tripsOn($today),
            ],
            'pending'     => PendingWork::forUser(Auth::user()),
            'away'        => [
                'leave'       => LeaveRequest::countOnDate($today),
                'travel'      => TravelRequest::countOnDate($today),
                'leaveList'   => LeaveAdmin::isManager(Auth::user()),
                'travelList'  => TravelAdmin::isStaff(Auth::user()),
            ],
            'balance'     => LeaveService::vacationBalance(Auth::user()->id, $today),
            'trend'       => $trend,
            'roomUsage'   => $roomUsage,
            'statusMix'   => [
                'labels' => ['รออนุมัติ', 'อนุมัติแล้ว', 'ไม่อนุมัติ', 'ยกเลิก'],
                'values' => [$counts['pending'], $counts['approved'], $counts['rejected'], $counts['cancelled']],
            ],
        ]);
    }
}
