<?php

declare(strict_types=1);

/** Leave rules that need no database: php tests/smoke_leave.php */

use App\Models\BudgetYear;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Services\LeaveService;

require __DIR__ . '/smoke.php';

check('weekdays Mon–Sun = 5', LeaveRequest::weekdays('2027-02-01', '2027-02-07') === 5);
check('weekend = 0', LeaveRequest::weekdays('2027-02-06', '2027-02-07') === 0);
check('holiday on a weekday is removed', LeaveRequest::weekdays('2027-02-01', '2027-02-05', ['2027-02-03', '2027-02-06']) === 4);
check('leap day counted', LeaveRequest::weekdays('2028-02-28', '2028-03-01') === 3);
check('calendar days', LeaveRequest::calendarDays('2027-02-01', '2027-02-01') === 1 && LeaveRequest::calendarDays('2026-12-31', '2027-01-01') === 2);
check('uncovered days', LeaveRequest::hasUncovered('2027-02-01', '2027-02-03', [['start_date' => '2027-02-01', 'end_date' => '2027-02-02']]));
check('fully covered', !LeaveRequest::hasUncovered('2027-02-01', '2027-02-03', [['start_date' => '2027-02-01', 'end_date' => '2027-02-02'], ['start_date' => '2027-02-03', 'end_date' => '2027-02-03']]));
check('stage order', array_column(LeaveService::STAGES, 'next') === ['checked', 'reviewed', 'approved']);
check('budget year October', BudgetYear::yearByMonth('2026-09-30', 10) === 2569 && BudgetYear::yearByMonth('2026-10-01', 10) === 2570);
check('budget year January', BudgetYear::yearByMonth('2026-12-29', 1) === 2569);
check('unknown column refused', throws(static fn () => LeaveRequest::insert(['status = 1 --' => 1])));
check('unknown stage refused', throws(static fn () => LeaveRequest::queue('approved', 1)));
check('holiday formats', Holiday::parse("1/1/2570, วันขึ้นปีใหม่\n2027-04-13\tวันสงกรานต์")['items'] === ['2027-01-01' => 'วันขึ้นปีใหม่', '2027-04-13' => 'วันสงกรานต์']);
check('bad holiday refused', Holiday::parse('31/2/2570, x')['error'] !== null && Holiday::parse('2027-01-01')['error'] !== null);
finish();
