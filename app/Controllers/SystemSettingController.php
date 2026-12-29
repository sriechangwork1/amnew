<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\BudgetYear;
use App\Models\Holiday;

/** Settings shared by every module: public holidays and budget years. */
final class SystemSettingController extends Controller
{
    public function holidays(): void
    {
        $this->view('settings/holidays', [
            'pageTitle' => 'วันหยุดราชการ', 'holidays' => Holiday::all(),
            'old' => Session::pull('_old', []), 'errors' => Session::pull('_errors', []),
        ]);
    }

    public function importHolidays(): void
    {
        $text = $this->input('holidays');
        $parsed = Holiday::parse(mb_substr($text, 0, 50000));
        if ($parsed['error'] !== null) {
            $this->backWithErrors('/settings/holidays', ['holidays' => $parsed['error']]);
        }
        Holiday::import($parsed['items']);
        Session::flash('success', 'บันทึกวันหยุด ' . count($parsed['items']) . ' วันแล้ว');
        redirect('/settings/holidays');
    }

    public function deleteHoliday(): void
    {
        $date = $this->dateOrNull($_POST['date'] ?? null);
        if ($date !== null) {
            Holiday::delete($date);
            Session::flash('success', 'ลบวันหยุดแล้ว');
        }
        redirect('/settings/holidays');
    }

    public function budgetYears(): void
    {
        $this->view('settings/budget_years', [
            'pageTitle' => 'ปีงบประมาณ', 'years' => BudgetYear::all(), 'current' => BudgetYear::current(), 'today' => BudgetYear::forDate(date('Y-m-d')),
            'old' => Session::pull('_old', []), 'errors' => Session::pull('_errors', []),
        ]);
    }

    public function saveBudgetYear(): void
    {
        $validator = Validator::make($_POST, [
            'fiscal_year' => 'required|integer|gte:2500|lte:2700', 'start_date' => 'required|date', 'end_date' => 'required|date',
        ]);
        $errors = $validator->errors();
        if ($errors === []) {
            [$year, $start, $end] = [(int) $_POST['fiscal_year'], $this->input('start_date'), $this->input('end_date')];
            if ($start >= $end) {
                $errors['end_date'] = 'วันสิ้นสุดต้องอยู่หลังวันเริ่มต้น';
            } elseif (($other = BudgetYear::overlapping($year, $start, $end)) !== null) {
                $errors['start_date'] = "ช่วงวันที่ซ้อนกับปีงบประมาณ {$other}";
            }
        }
        if ($errors !== []) {
            $this->backWithErrors('/settings/budget-years', $errors);
        }
        BudgetYear::save($year, $start, $end, isset($_POST['is_current']));
        Session::flash('success', "บันทึกปีงบประมาณ {$year} แล้ว");
        redirect('/settings/budget-years');
    }

    public function deleteBudgetYear(string $year): void
    {
        BudgetYear::delete((int) $year);
        Session::flash('success', 'ลบการกำหนดปีงบประมาณแล้ว ระบบจะใช้ช่วงวันที่ตามค่าเริ่มต้น');
        redirect('/settings/budget-years');
    }
}
