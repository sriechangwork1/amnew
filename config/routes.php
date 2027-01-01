<?php

declare(strict_types=1);

use App\Core\Router;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\DocumentController;
use App\Controllers\LeaveReportController;
use App\Controllers\LeaveRequestController;
use App\Controllers\LeaveSettingController;
use App\Controllers\SystemSettingController;
use App\Controllers\UserController;
use App\Controllers\BookingController;
use App\Controllers\RoomController;
use App\Controllers\ExportController;
use App\Controllers\VehicleRequestController;
use App\Controllers\VehicleReportController;
use App\Controllers\VehicleSettingController;
use App\Controllers\TravelRequestController;
use App\Controllers\TravelSettingController;
use App\Controllers\ZoomBookingController;
use App\Controllers\ZoomSettingController;

/** @var Router $router */

$router->get('/', [DashboardController::class, 'index'], ['auth']);
$router->get('/dashboard', [DashboardController::class, 'index'], ['auth']);

$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest']);
$router->get('/auth/thaid', [AuthController::class, 'thaid'], ['guest']);
$router->get('/auth/thaid/callback', [AuthController::class, 'thaidCallback'], ['guest']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth_any']);
$router->get('/password', [AuthController::class, 'showPassword'], ['auth_any']);
$router->post('/password', [AuthController::class, 'savePassword'], ['auth_any']);

// ----- จองห้องประชุม -----
$router->get('/bookings/calendar', [BookingController::class, 'calendar'], ['auth']);
$router->get('/bookings', [BookingController::class, 'index'], ['auth']);
$router->get('/bookings/create', [BookingController::class, 'create'], ['auth']);
$router->post('/bookings', [BookingController::class, 'store'], ['auth']);
$router->get('/bookings/{id}', [BookingController::class, 'show'], ['auth']);
$router->post('/bookings/{id}/cancel', [BookingController::class, 'cancel'], ['auth']);
$router->post('/bookings/{id}/approve', [BookingController::class, 'approve'], ['auth', 'officer']);
$router->post('/bookings/{id}/reject', [BookingController::class, 'reject'], ['auth', 'officer']);

$router->get('/rooms', [RoomController::class, 'index'], ['auth', 'officer']);
$router->post('/rooms/{id}/toggle', [RoomController::class, 'toggle'], ['auth', 'officer']);

// ----- จอง Zoom -----
$router->get('/zoom', [ZoomBookingController::class, 'index'], ['auth']);
$router->get('/zoom/schedule', [ZoomBookingController::class, 'schedule'], ['auth']);
$router->get('/zoom/create', [ZoomBookingController::class, 'create'], ['auth']);
$router->post('/zoom', [ZoomBookingController::class, 'store'], ['auth']);
$router->get('/zoom/settings', [ZoomSettingController::class, 'index'], ['auth', 'officer']);
$router->post('/zoom/settings/test', [ZoomSettingController::class, 'test'], ['auth', 'officer']);
$router->post('/zoom/settings/accounts', [ZoomSettingController::class, 'save'], ['auth', 'officer']);
$router->post('/zoom/settings/accounts/{id}/toggle', [ZoomSettingController::class, 'toggle'], ['auth', 'officer']);
$router->get('/zoom/{id}', [ZoomBookingController::class, 'show'], ['auth']);
$router->post('/zoom/{id}/cancel', [ZoomBookingController::class, 'cancel'], ['auth']);
$router->post('/zoom/{id}/host-key', [ZoomBookingController::class, 'hostKey'], ['auth']);
$router->post('/zoom/{id}/approve', [ZoomBookingController::class, 'approve'], ['auth', 'officer']);
$router->post('/zoom/{id}/reject', [ZoomBookingController::class, 'reject'], ['auth', 'officer']);
$router->post('/zoom/{id}/account', [ZoomBookingController::class, 'move'], ['auth', 'officer']);
$router->post('/zoom/{id}/meeting', [ZoomBookingController::class, 'createMeeting'], ['auth', 'officer']);
$router->post('/zoom/{id}/link', [ZoomBookingController::class, 'saveLink'], ['auth', 'officer']);

// ----- ขอใช้ยานพาหนะ -----
// Literal paths are registered before {id} routes so "create" is never read as an id.
$router->get('/vehicles/requests', [VehicleRequestController::class, 'index'], ['auth']);
$router->get('/vehicles/requests/create', [VehicleRequestController::class, 'create'], ['auth']);
$router->post('/vehicles/requests', [VehicleRequestController::class, 'store'], ['auth']);
$router->get('/vehicles/requests/{id}', [VehicleRequestController::class, 'show'], ['auth']);
$router->post('/vehicles/requests/{id}/cancel', [VehicleRequestController::class, 'cancel'], ['auth']);
$router->post('/vehicles/requests/{id}/decide', [VehicleRequestController::class, 'decide'], ['auth']);

// ----- รายงานการใช้ยานพาหนะ -----
$router->get('/vehicles/reports', [VehicleReportController::class, 'index'], ['auth']);
$router->get('/vehicles/reports/create', [VehicleReportController::class, 'create'], ['auth']);
$router->post('/vehicles/reports', [VehicleReportController::class, 'store'], ['auth']);

// ----- ตั้งค่ายานพาหนะ (เจ้าหน้าที่ระบบ) -----
$router->get('/vehicles/settings', [VehicleSettingController::class, 'index'], ['auth', 'officer']);
$router->post('/vehicles/settings/vehicles', [VehicleSettingController::class, 'storeVehicle'], ['auth', 'officer']);
$router->post('/vehicles/settings/vehicles/{id}/toggle', [VehicleSettingController::class, 'toggleVehicle'], ['auth', 'officer']);
$router->post('/vehicles/settings/types', [VehicleSettingController::class, 'storeType'], ['auth', 'officer']);
$router->post('/vehicles/settings/types/{id}/toggle', [VehicleSettingController::class, 'toggleType'], ['auth', 'officer']);
$router->post('/vehicles/settings/drivers', [VehicleSettingController::class, 'storeDriver'], ['auth', 'officer']);
$router->post('/vehicles/settings/drivers/{id}/toggle', [VehicleSettingController::class, 'toggleDriver'], ['auth', 'officer']);
$router->post('/vehicles/settings/permissions', [VehicleSettingController::class, 'savePermissions'], ['auth', 'officer']);

// ----- ขออนุญาตไปราชการ -----
// Literal paths first so "create" and "by-date" are never read as an {id}.
$router->get('/travel/requests', [TravelRequestController::class, 'index'], ['auth']);
$router->get('/travel/requests/create', [TravelRequestController::class, 'create'], ['auth']);
$router->post('/travel/requests', [TravelRequestController::class, 'store'], ['auth']);
$router->get('/travel/by-date', [TravelRequestController::class, 'byDate'], ['auth']);
$router->get('/travel/requests/{id}', [TravelRequestController::class, 'show'], ['auth']);
$router->post('/travel/requests/{id}/cancel', [TravelRequestController::class, 'cancel'], ['auth']);
$router->post('/travel/requests/{id}/decide', [TravelRequestController::class, 'decide'], ['auth']);
$router->post('/travel/requests/{id}/report', [TravelRequestController::class, 'report'], ['auth']);

// ----- ตั้งค่าขออนุญาตไปราชการ (เจ้าหน้าที่ / ผู้ดูแลระบบ) -----
$router->get('/travel/settings', [TravelSettingController::class, 'index'], ['auth', 'officer']);
$router->post('/travel/settings', [TravelSettingController::class, 'save'], ['auth', 'officer']);

$router->get('/export/bookings.xlsx', [ExportController::class, 'excel'], ['auth', 'officer']);
$router->get('/export/bookings.pdf', [ExportController::class, 'pdf'], ['auth', 'officer']);
$router->get('/export/vehicle-reports.xlsx', [ExportController::class, 'vehicleExcel'], ['auth']);
$router->get('/export/vehicle-reports.pdf', [ExportController::class, 'vehiclePdf'], ['auth']);

// ----- เอกสาร (ตรวจ canView ของคำขอทุกครั้ง) -----
$router->get('/documents/{id}', [DocumentController::class, 'download'], ['auth']);
$router->get('/documents/{id}/preview', [DocumentController::class, 'preview'], ['auth']);

// ----- ขอลาออนไลน์ -----
$router->get('/leave/requests', [LeaveRequestController::class, 'index'], ['auth']);
$router->get('/leave/requests/create', [LeaveRequestController::class, 'create'], ['auth']);
$router->get('/leave/requests/days', [LeaveRequestController::class, 'days'], ['auth']);
$router->post('/leave/requests', [LeaveRequestController::class, 'store'], ['auth']);
$router->get('/leave/requests/{id}', [LeaveRequestController::class, 'show'], ['auth']);
$router->get('/leave/requests/{id}/edit', [LeaveRequestController::class, 'edit'], ['auth']);
$router->post('/leave/requests/{id}', [LeaveRequestController::class, 'update'], ['auth']);
$router->post('/leave/requests/{id}/withdraw', [LeaveRequestController::class, 'withdraw'], ['auth']);
$router->post('/leave/requests/{id}/decide', [LeaveRequestController::class, 'decide'], ['auth']);

$router->get('/leave/cancel', [LeaveRequestController::class, 'cancelIndex'], ['auth']);
$router->get('/leave/cancel/create', [LeaveRequestController::class, 'cancelCreate'], ['auth']);
$router->post('/leave/cancel', [LeaveRequestController::class, 'cancelStore'], ['auth']);
$router->get('/leave/handover', [LeaveRequestController::class, 'handover'], ['auth']);
$router->post('/leave/handover/{id}/confirm', [LeaveRequestController::class, 'confirmHandover'], ['auth']);

// ----- พิจารณาการลา (ตรวจสิทธิ์รายคำขอใน LeaveService) -----
$router->get('/leave/checker', [LeaveRequestController::class, 'checker'], ['auth']);
$router->get('/leave/reviewer', [LeaveRequestController::class, 'reviewer'], ['auth']);
$router->get('/leave/grant', [LeaveRequestController::class, 'grant'], ['auth']);
$router->post('/leave/grant', [LeaveRequestController::class, 'grantSelected'], ['auth']);

// ----- ทะเบียนและสถิติการลา (LeaveReportController จำกัดเฉพาะเจ้าหน้าที่การลา/ผู้ดูแล) -----
$router->get('/leave/register', [LeaveReportController::class, 'register'], ['auth']);
$router->get('/leave/register.xlsx', [LeaveReportController::class, 'registerExcel'], ['auth']);
$router->get('/leave/register.pdf', [LeaveReportController::class, 'registerPdf'], ['auth']);
$router->get('/leave/by-date', [LeaveReportController::class, 'byDate'], ['auth']);
$router->get('/leave/balances', [LeaveReportController::class, 'balances'], ['auth']);
$router->get('/leave/stats', [LeaveReportController::class, 'stats'], ['auth']);
$router->get('/leave/stats/schools', [LeaveReportController::class, 'schoolStats'], ['auth']);
$router->get('/leave/stats.xlsx', [LeaveReportController::class, 'statsExcel'], ['auth']);
$router->get('/leave/stats.pdf', [LeaveReportController::class, 'statsPdf'], ['auth']);

// ----- ตั้งค่าการลา -----
$router->get('/leave/settings/staff', [LeaveSettingController::class, 'staff'], ['auth', 'officer']);
$router->post('/leave/settings/staff', [LeaveSettingController::class, 'saveStaff'], ['auth', 'officer']);
$router->get('/leave/settings/assign', [LeaveSettingController::class, 'assign'], ['auth', 'officer']);
$router->post('/leave/settings/assign', [LeaveSettingController::class, 'saveAssign'], ['auth', 'officer']);
$router->get('/leave/settings/delegates', [LeaveSettingController::class, 'delegates'], ['auth', 'officer']);
$router->post('/leave/settings/delegates', [LeaveSettingController::class, 'saveDelegates'], ['auth', 'officer']);
$router->get('/leave/settings/school-approvers', [LeaveSettingController::class, 'schoolApprovers'], ['auth', 'officer']);
$router->post('/leave/settings/school-approvers', [LeaveSettingController::class, 'saveSchoolApprover'], ['auth', 'officer']);
$router->post('/leave/settings/school-approvers/{id}/delete', [LeaveSettingController::class, 'deleteSchoolApprover'], ['auth', 'officer']);
$router->get('/leave/settings/balances', [LeaveSettingController::class, 'balances'], ['auth', 'officer']);
$router->post('/leave/settings/balances', [LeaveSettingController::class, 'saveBalances'], ['auth', 'officer']);

// ----- ตั้งค่าระบบ -----
$router->get('/settings/holidays', [SystemSettingController::class, 'holidays'], ['auth', 'officer']);
$router->post('/settings/holidays', [SystemSettingController::class, 'importHolidays'], ['auth', 'officer']);
$router->post('/settings/holidays/delete', [SystemSettingController::class, 'deleteHoliday'], ['auth', 'officer']);
$router->get('/settings/budget-years', [SystemSettingController::class, 'budgetYears'], ['auth', 'officer']);
$router->post('/settings/budget-years', [SystemSettingController::class, 'saveBudgetYear'], ['auth', 'officer']);
$router->post('/settings/budget-years/{year}/delete', [SystemSettingController::class, 'deleteBudgetYear'], ['auth', 'officer']);

// ----- ผู้ใช้งาน -----
$router->get('/settings/users', [UserController::class, 'index'], ['auth', 'officer']);
$router->get('/settings/users/create', [UserController::class, 'create'], ['auth', 'officer']);
$router->post('/settings/users', [UserController::class, 'store'], ['auth', 'officer']);
$router->get('/settings/users/{id}/edit', [UserController::class, 'edit'], ['auth', 'officer']);
$router->post('/settings/users/{id}', [UserController::class, 'update'], ['auth', 'officer']);
$router->post('/settings/users/{id}/password', [UserController::class, 'resetPassword'], ['auth', 'officer']);
