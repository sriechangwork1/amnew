<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\BudgetYear;
use App\Models\LeaveAdmin;
use App\Models\LeaveRequest;
use App\Services\PdfService;
use App\Services\SheetService;

/** Registers and statistics. Personal data: leave clerks and system officers only. */
final class LeaveReportController extends Controller
{
    private const REGISTER_HEADERS = ['เลขที่', 'วันที่ยื่น', 'ผู้ลา', 'หน่วยงาน', 'ประเภท', 'ตั้งแต่', 'ถึง', 'วันทำการ', 'ผู้อนุมัติ', 'สถานะ'];

    public function __construct()
    {
        if (!LeaveAdmin::isManager(Auth::user())) {
            abort(403, 'เฉพาะเจ้าหน้าที่การลาและผู้ดูแลระบบ');
        }
    }

    public function register(): void
    {
        $filters = $this->filters();
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = LeaveRequest::register($filters, $page);
        $pages = max(1, (int) ceil($result['total'] / LeaveRequest::PER_PAGE));
        if ($page > $pages) {
            $page = $pages;
            $result = LeaveRequest::register($filters, $page);
        }
        $this->view('leave/register', [
            'pageTitle' => 'ทะเบียนการลาทั้งหมด', 'result' => $result, 'filters' => $filters, 'page' => $page, 'pages' => $pages,
            'query' => http_build_query(array_filter($filters)),
        ]);
    }

    public function registerExcel(): void
    {
        SheetService::download('ทะเบียนการลา', self::REGISTER_HEADERS, $this->registerRows(), 'leave-register-' . date('Ymd') . '.xlsx');
    }

    public function registerPdf(): void
    {
        $f = $this->filters();
        PdfService::download('leave', 'pdf/table', [
            'title' => 'ทะเบียนการลา', 'headers' => self::REGISTER_HEADERS, 'rows' => $this->registerRows(),
            'subtitle' => 'ช่วงวันที่ลา ' . ($f['from'] ? thai_date($f['from'], true) : 'ทั้งหมด') . ' ถึง ' . ($f['to'] ? thai_date($f['to'], true) : 'ปัจจุบัน'),
        ], 'ทะเบียนการลา', 'leave-register-' . date('Ymd') . '.pdf');
    }

    public function byDate(): void
    {
        $date = $this->dateOrNull($_GET['date'] ?? null) ?? date('Y-m-d');
        $this->view('leave/by_date', ['pageTitle' => 'รายการลาตามวันที่', 'date' => $date, 'requests' => LeaveRequest::onDate($date)]);
    }

    public function balances(): void
    {
        $year = $this->year();
        $this->view('leave/balances', [
            'pageTitle' => 'ทะเบียนวันลาพักผ่อนสะสม', 'rows' => LeaveAdmin::balances($year), 'year' => $year, 'years' => BudgetYear::options(),
        ]);
    }

    public function stats(): void
    {
        $this->showStats(false);
    }

    public function schoolStats(): void
    {
        $this->showStats(true);
    }

    public function statsExcel(): void
    {
        [$headers, $rows, $title] = $this->statsTable();
        SheetService::download('สถิติการลา', $headers, $rows, 'leave-stats-' . $this->year() . '.xlsx');
    }

    public function statsPdf(): void
    {
        [$headers, $rows, $title] = $this->statsTable();
        PdfService::download('leave', 'pdf/table', [
            'title' => $title, 'subtitle' => 'ปีงบประมาณ ' . $this->year(), 'headers' => $headers, 'rows' => $rows,
        ], $title, 'leave-stats-' . $this->year() . '.pdf');
    }

    private function showStats(bool $schools): void
    {
        $year = $this->year();
        $types = $this->types();
        $range = BudgetYear::get($year);
        $this->view('leave/stats', [
            'pageTitle' => $schools ? 'สถิติลา ผอ.โรงเรียน' : 'สถิติ' . implode(' ', array_intersect_key(LeaveRequest::TYPES, array_flip($types))),
            'rows' => LeaveRequest::stats($range['start'], $range['end'], $schools),
            'types' => $types, 'schools' => $schools, 'year' => $year, 'range' => $range, 'years' => BudgetYear::options(),
        ]);
    }

    /** @return array{0: string[], 1: array<int, array<int, mixed>>, 2: string} */
    private function statsTable(): array
    {
        $schools = ($_GET['schools'] ?? '') === '1';
        $types = $this->types();
        $range = BudgetYear::get($this->year());
        $headers = ['ชื่อ-สกุล', $schools ? 'โรงเรียน' : 'หน่วยงาน'];
        foreach ($types as $type) {
            array_push($headers, LeaveRequest::TYPES[$type] . ' (ครั้ง)', LeaveRequest::TYPES[$type] . ' (วัน)');
        }
        $headers[] = 'รวม (วัน)';
        $rows = array_map(static function (array $r) use ($types, $schools): array {
            $row = [$r['full_name'], (string) ($schools ? $r['school_name'] : $r['department'])];
            $total = 0.0;
            foreach ($types as $type) {
                array_push($row, (int) $r["{$type}_times"], (float) $r["{$type}_days"]);
                $total += (float) $r["{$type}_days"];
            }
            $row[] = $total;
            return $row;
        }, LeaveRequest::stats($range['start'], $range['end'], $schools));
        return [$headers, $rows, $schools ? 'สถิติลา ผอ.โรงเรียน' : 'สถิติการลา'];
    }

    /** @return array<int, array<int, mixed>> */
    private function registerRows(): array
    {
        return array_map(static fn (array $r): array => [
            leave_no((int) $r['id']), thai_date(substr((string) $r['created_at'], 0, 10)), $r['requester_name'], $r['requester_dept'],
            LeaveRequest::title($r), thai_date($r['start_date']), thai_date($r['end_date']), (float) $r['days'],
            (string) $r['approver_name'], LeaveRequest::statusLabel($r['status']),
        ], LeaveRequest::register($this->filters(), null)['rows']);
    }

    /** @return array{q: string, type: string, status: string, kind: string, from: ?string, to: ?string} */
    private function filters(): array
    {
        $pick = static function (string $key, array $allowed): string {
            $v = $_GET[$key] ?? '';
            return is_string($v) && in_array($v, $allowed, true) ? $v : '';
        };
        return [
            'q'      => mb_substr($this->input('q'), 0, 100),
            'type'   => $pick('type', array_keys(LeaveRequest::TYPES)),
            'status' => $pick('status', LeaveRequest::STATUSES),
            'kind'   => $pick('kind', ['leave', 'cancel']),
            'from'   => $this->dateOrNull($_GET['from'] ?? null),
            'to'     => $this->dateOrNull($_GET['to'] ?? null),
        ];
    }

    /** @return string[] */
    private function types(): array
    {
        $types = array_values(array_intersect(array_keys(LeaveRequest::TYPES), explode(',', $this->input('type'))));
        return $types !== [] ? $types : array_keys(LeaveRequest::TYPES);
    }

    private function year(): int
    {
        $fy = filter_var($_GET['fy'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2500, 'max_range' => 2700]]);
        return $fy !== false && $fy !== null ? $fy : BudgetYear::current()['year'];
    }
}
