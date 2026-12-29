<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Core\Validator;
use App\Models\BudgetYear;
use App\Models\LeaveAdmin;
use App\Models\User;

final class LeaveSettingController extends Controller
{
    public function staff(): void
    {
        $this->members('leave_staff', 'staff', 'เจ้าหน้าที่การลา', 'ผู้ตรวจสอบคำขอขั้นต้น และดูทะเบียน/สถิติการลาทั้งหมดได้');
    }

    public function saveStaff(): void
    {
        $this->saveMembers('leave_staff', 'staff');
    }

    public function delegates(): void
    {
        $this->members('leave_delegates', 'delegates', 'ผู้ปฏิบัติราชการแทน ผอ.สพท.', 'ผู้ขอเลือกบุคคลในรายชื่อนี้เป็นผู้อนุมัติแทนได้เมื่อผู้อนุมัติปกติไม่อยู่');
    }

    public function saveDelegates(): void
    {
        $this->saveMembers('leave_delegates', 'delegates');
    }

    public function assign(): void
    {
        $this->view('leave/settings/assign', [
            'pageTitle' => 'ตั้งค่าการลา', 'tab' => 'assign', 'people' => LeaveAdmin::assignments(), 'users' => User::active(),
        ]);
    }

    public function saveAssign(): void
    {
        $valid = array_column(User::active(), 'id');
        $reviewers = is_array($_POST['reviewer'] ?? null) ? $_POST['reviewer'] : [];
        $approvers = is_array($_POST['approver'] ?? null) ? $_POST['approver'] : [];
        $assign = [];
        foreach (array_column(LeaveAdmin::assignments(), 'id') as $userId) {
            if (!array_key_exists($userId, $reviewers) || !array_key_exists($userId, $approvers)) {
                continue; // row was not on the submitted page
            }
            $pick = static fn (mixed $v): ?int => is_string($v) && ctype_digit($v) && in_array((int) $v, $valid, true) && (int) $v !== (int) $userId ? (int) $v : null;
            $assign[(int) $userId] = ['reviewer' => $pick($reviewers[$userId]), 'approver' => $pick($approvers[$userId])];
        }
        LeaveAdmin::saveAssignments($assign);
        $this->saved('assign');
    }

    public function schoolApprovers(): void
    {
        $this->view('leave/settings/school_approvers', [
            'pageTitle' => 'ตั้งค่าการลา', 'tab' => 'school-approvers', 'rows' => LeaveAdmin::schoolApprovers(), 'users' => User::active(),
            'old' => Session::pull('_old', []), 'errors' => Session::pull('_errors', []),
        ]);
    }

    public function saveSchoolApprover(): void
    {
        $validator = Validator::make($_POST, [
            'user_id' => 'required|integer|gte:1', 'approver_id' => 'required|integer|gte:1', 'school_name' => 'required|string|min:3|max:150',
        ]);
        $errors = $validator->errors();
        $valid = array_column(User::active(), 'id');
        foreach (['user_id', 'approver_id'] as $field) {
            if (!isset($errors[$field]) && !in_array((int) $_POST[$field], $valid, true)) {
                $errors[$field] = 'ค่าที่เลือกไม่ถูกต้อง';
            }
        }
        if ($errors === [] && (int) $_POST['user_id'] === (int) $_POST['approver_id']) {
            $errors['approver_id'] = 'ผู้อนุมัติต้องไม่ใช่ตัว ผอ.โรงเรียนเอง';
        }
        if ($errors !== []) {
            $this->backWithErrors('/leave/settings/school-approvers', $errors);
        }
        LeaveAdmin::saveSchoolApprover((int) $_POST['user_id'], $this->input('school_name'), (int) $_POST['approver_id']);
        $this->saved('school-approvers');
    }

    public function deleteSchoolApprover(string $id): void
    {
        LeaveAdmin::deleteSchoolApprover((int) $id);
        $this->saved('school-approvers');
    }

    public function balances(): void
    {
        $fy = filter_var($_GET['fy'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2500, 'max_range' => 2700]]);
        $year = $fy !== false && $fy !== null ? $fy : BudgetYear::current()['year'];
        $this->view('leave/settings/balances', [
            'pageTitle' => 'ตั้งค่าการลา', 'tab' => 'balances', 'year' => $year, 'years' => BudgetYear::options(), 'rows' => LeaveAdmin::balances($year),
        ]);
    }

    public function saveBalances(): void
    {
        $year = filter_var($_POST['fy'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2500, 'max_range' => 2700]]);
        if ($year === false || $year === null) {
            Session::flash('error', 'ปีงบประมาณไม่ถูกต้อง');
            redirect('/leave/settings/balances');
        }
        $carried = is_array($_POST['carried'] ?? null) ? $_POST['carried'] : [];
        $annual = is_array($_POST['annual'] ?? null) ? $_POST['annual'] : [];
        $number = static fn (mixed $v): ?float => is_string($v) && preg_match('/^\d{1,3}(\.[05])?$/', trim($v)) === 1 ? (float) $v : null;
        $rows = [];
        foreach (LeaveAdmin::balances($year) as $r) {
            $id = $r['id'];
            if (!isset($carried[$id], $annual[$id])) {
                continue;
            }
            $c = $number($carried[$id]);
            $a = $number($annual[$id]);
            if ($c === null || $a === null) {
                Session::flash('error', 'จำนวนวันของ ' . $r['full_name'] . ' ไม่ถูกต้อง (ใช้ตัวเลข 0 ขึ้นไป ทศนิยมได้เฉพาะ .5)');
                redirect('/leave/settings/balances?fy=' . $year);
            }
            if ($c !== $r['carried'] || $a !== $r['annual']) {
                $rows[$id] = ['carried' => $c, 'annual' => $a];
            }
        }
        LeaveAdmin::saveBalances($year, $rows);
        $this->saved('balances?fy=' . $year);
    }

    private function members(string $table, string $tab, string $title, string $hint): void
    {
        $this->view('leave/settings/members', [
            'pageTitle' => 'ตั้งค่าการลา', 'tab' => $tab, 'title' => $title, 'hint' => $hint,
            'users' => User::active(), 'members' => LeaveAdmin::members($table),
        ]);
    }

    private function saveMembers(string $table, string $tab): never
    {
        $raw = is_array($_POST['members'] ?? null) ? $_POST['members'] : [];
        $ids = array_map(static fn (mixed $v): int => is_string($v) && ctype_digit($v) ? (int) $v : 0, $raw);
        LeaveAdmin::replaceMembers($table, array_values(array_intersect(array_column(User::active(), 'id'), $ids)));
        $this->saved($tab);
    }

    private function saved(string $tab): never
    {
        Session::flash('success', 'บันทึกการตั้งค่าแล้ว');
        redirect('/leave/settings/' . $tab);
    }
}
