<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Csrf;
use App\Core\View;

if (!function_exists('e')) {
    /** Escape output for HTML (XSS protection). */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return App::config($key, $default);
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = (string) config('app.url', '');
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    /** URL of a file in public/assets that changes when the file does, so browsers never keep an old copy. */
    function asset(string $path): string
    {
        $file = App::instance()->basePath . '/public/assets/' . $path;
        return url('assets/' . $path) . '?v=' . (is_file($file) ? filemtime($file) : 0);
    }
}

if (!function_exists('module_of')) {
    /** Key in config/modules.php of the module a path belongs to. */
    function module_of(string $path): string
    {
        foreach (config('modules') as $key => $module) {
            foreach ($module['paths'] as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    return $key;
                }
            }
        }
        return 'home';
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('flash')) {
    /** Read and clear one flash message. */
    function flash(string $key): ?string
    {
        $messages = $_SESSION['_flash'] ?? [];
        if (!isset($messages[$key])) {
            return null;
        }
        $message = (string) $messages[$key];
        unset($messages[$key]);
        $_SESSION['_flash'] = $messages;
        return $message;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): never
    {
        header('Location: ' . url($path), true, 303);
        exit;
    }
}

if (!function_exists('abort')) {
    function abort(int $code, string $message = ''): never
    {
        http_response_code($code);
        View::render('errors/' . $code, ['message' => $message], 'layouts/plain');
        exit;
    }
}

if (!function_exists('thai_date')) {
    /** 2026-12-29 -> "29 ธ.ค. 69" (พ.ศ. two digits, for compact tables). */
    function thai_date(?string $date, bool $full = false): string
    {
        if ($date === null || $date === '') {
            return '-';
        }
        $months = $full
            ? ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม']
            : ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        return $d . ' ' . $months[$m - 1] . ' ' . ($y + 543);
    }
}

if (!function_exists('thai_time')) {
    function thai_time(?string $time): string
    {
        return $time === null ? '-' : substr($time, 0, 5);
    }
}

if (!function_exists('request_no')) {
    /** Display number for a vehicle request, e.g. VR-00012. */
    function request_no(int $id): string
    {
        return 'VR-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('fmt_datetime')) {
    /** "2026-12-30 08:30:00" -> "30 ธ.ค. 69 เวลา 08.30 น." */
    function fmt_datetime(?string $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }
        return thai_date(substr($value, 0, 10)) . ' เวลา ' . str_replace(':', '.', substr($value, 11, 5)) . ' น.';
    }
}

if (!function_exists('period_of')) {
    /** Key in config/periods.php that matches two H:i times exactly, or null. */
    function period_of(string $start, string $end): ?string
    {
        foreach (config('periods') as $key => $period) {
            if ($period['time'] === [$start, $end]) {
                return $key;
            }
        }
        return null;
    }
}

if (!function_exists('fmt_time_range')) {
    /** "08.30–12.00 น. (ครึ่งวันเช้า)" from two H:i times on the same day. */
    function fmt_time_range(string $start, string $end): string
    {
        $period = period_of($start, $end);
        return str_replace(':', '.', "{$start}–{$end}") . ' น.' . ($period === null ? '' : ' (' . config("periods.{$period}.label") . ')');
    }
}

if (!function_exists('status_label')) {
    function status_label(string $status): string
    {
        return match ($status) {
            'pending'   => 'รออนุมัติ',
            'approved'  => 'อนุมัติแล้ว',
            'rejected'  => 'ไม่อนุมัติ',
            'cancelled' => 'ยกเลิกแล้ว',
            'officer_checked' => 'รอความเห็นชอบ',
            'reviewed'        => 'รออนุมัติ',
            'submitted'       => 'รอเจ้าหน้าที่',
            'clerk_checked'   => 'รอผู้บังคับบัญชาขั้นต้น',
            default     => $status,
        };
    }
}

if (!function_exists('booking_no')) {
    /** Room booking number, e.g. BK-00012. */
    function booking_no(int $id): string
    {
        return sprintf('BK-%05d', $id);
    }
}

if (!function_exists('leave_no')) {
    /** Leave request number, e.g. LV-00012. */
    function leave_no(int $id): string
    {
        return sprintf('LV-%05d', $id);
    }
}

if (!function_exists('fmt_days')) {
    /** 3.0 -> "3", 2.5 -> "2.5" */
    function fmt_days(float|string|null $days): string
    {
        return rtrim(rtrim(number_format((float) $days, 1), '0'), '.');
    }
}

if (!function_exists('log_label')) {
    /** Thai label for an action recorded in a *_logs table. */
    function log_label(string $action): string
    {
        return match ($action) {
            'created'            => 'ยื่นคำขอ',
            'edited'             => 'แก้ไขคำขอ',
            'forwarded'          => 'เห็นชอบและส่งต่อ',
            'approved'           => 'อนุมัติ',
            'rejected'           => 'ไม่อนุมัติ',
            'cancelled'          => 'ยกเลิกคำขอ',
            'reported'           => 'บันทึกรายงาน',
            'link_created'       => 'ระบบสร้างห้อง Zoom',
            'link_saved'         => 'บันทึกลิงก์ Zoom',
            'link_failed'        => 'สร้างห้อง Zoom ไม่สำเร็จ',
            'account_changed'    => 'เปลี่ยนบัญชี Zoom',
            'host_key_issued'    => 'ขอ Host Key',
            'host_key_failed'    => 'ขอ Host Key ไม่สำเร็จ',
            'delete_failed'      => 'ลบห้องใน Zoom ไม่สำเร็จ',
            'handover_confirmed' => 'ยืนยันรับมอบงาน',
            default              => $action,
        };
    }
}

if (!function_exists('travel_no')) {
    /** Travel-permission request number, e.g. TR-00012. */
    function travel_no(int $id): string
    {
        return sprintf('TR-%05d', $id);
    }
}
