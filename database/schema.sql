-- ระบบงานสำนักงาน · MySQL 8+ / MariaDB 10.6+ · utf8mb4
CREATE DATABASE IF NOT EXISTS room_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE room_booking;

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name     VARCHAR(150) NOT NULL,
    email         VARCHAR(150) NULL,
    department    VARCHAR(150) NOT NULL DEFAULT '',
    position      VARCHAR(150) NOT NULL DEFAULT '',
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    role          ENUM('requester','officer') NOT NULL DEFAULT 'requester',
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    -- HMAC ของเลขประจำตัวประชาชน (ไม่เก็บเลขจริง); password_hash ว่าง = เข้าด้วย ThaID เท่านั้น
    thaid_hash    CHAR(64)     NULL UNIQUE,
    thaid_last4   CHAR(4)      NULL,
    last_login_at DATETIME     NULL,
    last_login_method ENUM('password','thaid') NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ประวัติการจัดการบัญชี (detail = ชื่อคอลัมน์ที่เปลี่ยน ไม่เก็บค่า)
CREATE TABLE IF NOT EXISTS user_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    actor_id    INT UNSIGNED NOT NULL,
    action      ENUM('created','updated','password_reset') NOT NULL,
    detail      VARCHAR(255) NOT NULL DEFAULT '',
    created_at  DATETIME NOT NULL,
    INDEX idx_ulog_user (user_id, id),
    CONSTRAINT fk_ulog_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_ulog_actor FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rooms (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    capacity    SMALLINT UNSIGNED NOT NULL,
    equipment   VARCHAR(500) NOT NULL DEFAULT '',
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id      INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,
    purpose      VARCHAR(255) NOT NULL,
    attendees    SMALLINT UNSIGNED NOT NULL,
    services     JSON NULL,
    booking_date DATE NOT NULL,
    start_time   TIME NOT NULL,
    end_time     TIME NOT NULL,
    status       ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    remark       VARCHAR(500) NULL,
    approved_by  INT UNSIGNED NULL,
    decided_at   DATETIME NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_time CHECK (start_time < end_time),
    CONSTRAINT fk_booking_room FOREIGN KEY (room_id) REFERENCES rooms(id),
    CONSTRAINT fk_booking_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_booking_approver FOREIGN KEY (approved_by) REFERENCES users(id),
    INDEX idx_room_date_status (room_id, booking_date, status),
    INDEX idx_user (user_id),
    INDEX idx_status_date (status, booking_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS booking_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(30) NOT NULL,
    note        VARCHAR(500) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    INDEX idx_log_booking (booking_id)
) ENGINE=InnoDB;

-- ===== ยานพาหนะ (vehicle module) =====
CREATE TABLE IF NOT EXISTS vehicle_types (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vehicles (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type_id     INT UNSIGNED NOT NULL,
    name        VARCHAR(150) NOT NULL,
    plate       VARCHAR(30)  NOT NULL UNIQUE,
    seats       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vehicle_type FOREIGN KEY (type_id) REFERENCES vehicle_types(id),
    INDEX idx_vehicle_type (type_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS drivers (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name   VARCHAR(150) NOT NULL,
    phone       VARCHAR(30)  NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Who may act at each vehicle approval stage: checker (เจ้าหน้าที่), reviewer (ผู้ให้ความเห็นชอบ), approver (ผู้อนุมัติ)
CREATE TABLE IF NOT EXISTS vehicle_permissions (
    user_id  INT UNSIGNED NOT NULL,
    role     ENUM('checker','reviewer','approver') NOT NULL,
    PRIMARY KEY (user_id, role),
    CONSTRAINT fk_vperm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vehicle_requests (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL,
    vehicle_id       INT UNSIGNED NOT NULL,
    destination      VARCHAR(255) NOT NULL,
    purpose          VARCHAR(255) NOT NULL,
    start_at         DATETIME NOT NULL,
    end_at           DATETIME NOT NULL,
    passengers       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    controller_name  VARCHAR(150) NOT NULL,
    fuel_source      ENUM('none','central','project') NOT NULL DEFAULT 'none',
    fuel_activity    VARCHAR(255) NULL,
    fuel_amount      DECIMAL(10,2) NULL,
    self_drive       TINYINT(1) NOT NULL DEFAULT 0,
    private_car      TINYINT(1) NOT NULL DEFAULT 0,
    private_plate    VARCHAR(30)  NULL,
    private_driver   VARCHAR(150) NULL,
    driver_id        INT UNSIGNED NULL,
    status           ENUM('pending','officer_checked','reviewed','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    checker_id       INT UNSIGNED NULL,
    reviewer_id      INT UNSIGNED NULL,
    approver_id      INT UNSIGNED NULL,
    remark           VARCHAR(500) NULL,
    decided_at       DATETIME NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_vreq_time CHECK (start_at < end_at),
    CONSTRAINT fk_vreq_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_vreq_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    CONSTRAINT fk_vreq_driver FOREIGN KEY (driver_id) REFERENCES drivers(id),
    CONSTRAINT fk_vreq_checker FOREIGN KEY (checker_id) REFERENCES users(id),
    CONSTRAINT fk_vreq_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id),
    CONSTRAINT fk_vreq_approver FOREIGN KEY (approver_id) REFERENCES users(id),
    INDEX idx_vreq_vehicle_time (vehicle_id, status, start_at, end_at),
    INDEX idx_vreq_user (user_id),
    INDEX idx_vreq_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vehicle_request_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(30) NOT NULL,
    note        VARCHAR(500) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vlog_request FOREIGN KEY (request_id) REFERENCES vehicle_requests(id) ON DELETE CASCADE,
    INDEX idx_vlog_request (request_id)
) ENGINE=InnoDB;

-- รายงานการใช้ยานพาหนะ: one report per approved request
CREATE TABLE IF NOT EXISTS vehicle_reports (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id      INT UNSIGNED NOT NULL UNIQUE,
    reporter_id     INT UNSIGNED NOT NULL,
    report_date     DATE NOT NULL,
    odometer_start  INT UNSIGNED NOT NULL,
    odometer_end    INT UNSIGNED NOT NULL,
    fuel_remaining  DECIMAL(6,2) NOT NULL,
    remark          VARCHAR(500) NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_odometer CHECK (odometer_end >= odometer_start),
    CONSTRAINT fk_vrep_request FOREIGN KEY (request_id) REFERENCES vehicle_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_vrep_reporter FOREIGN KEY (reporter_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- ===== ขออนุญาตไปราชการ (travel permission) =====
-- เจ้าหน้าที่ที่บันทึกความเห็นขั้นต้น
CREATE TABLE IF NOT EXISTS travel_staff (
    user_id  INT UNSIGNED PRIMARY KEY,
    CONSTRAINT fk_tstaff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ผู้บังคับบัญชาขั้นต้น (ให้ความเห็นชอบ) และผู้อนุมัติ ของแต่ละคน
CREATE TABLE IF NOT EXISTS travel_assignments (
    user_id      INT UNSIGNED PRIMARY KEY,
    reviewer_id  INT UNSIGNED NULL,
    approver_id  INT UNSIGNED NULL,
    CONSTRAINT fk_tassign_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_tassign_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id),
    CONSTRAINT fk_tassign_approver FOREIGN KEY (approver_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- ผู้ปฏิบัติราชการแทนผู้อำนวยการ (เลือกเป็นผู้อนุมัติแทนได้)
CREATE TABLE IF NOT EXISTS travel_delegates (
    user_id  INT UNSIGNED PRIMARY KEY,
    CONSTRAINT fk_tdel_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS travel_requests (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id           INT UNSIGNED NOT NULL,
    subject           VARCHAR(255) NOT NULL,
    destination       VARCHAR(255) NOT NULL,
    vehicle           VARCHAR(255) NULL,
    skip_reviewer     TINYINT(1) NOT NULL DEFAULT 0,
    reviewer_id       INT UNSIGNED NULL,
    approver_id       INT UNSIGNED NOT NULL,
    status            ENUM('submitted','clerk_checked','reviewed','approved','rejected','cancelled') NOT NULL DEFAULT 'submitted',
    clerk_id          INT UNSIGNED NULL,
    clerk_comment     VARCHAR(1000) NULL,
    reviewer_comment  VARCHAR(1000) NULL,
    order_text        VARCHAR(1000) NULL,
    remark            VARCHAR(500) NULL,
    attachment_path   VARCHAR(255) NULL,
    attachment_name   VARCHAR(255) NULL,
    report_text       TEXT NULL,
    reported_at       DATETIME NULL,
    decided_at        DATETIME NULL,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_treq_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_treq_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id),
    CONSTRAINT fk_treq_approver FOREIGN KEY (approver_id) REFERENCES users(id),
    CONSTRAINT fk_treq_clerk FOREIGN KEY (clerk_id) REFERENCES users(id),
    INDEX idx_treq_user (user_id),
    INDEX idx_treq_status (status)
) ENGINE=InnoDB;

-- วันไปราชการ (เลือกได้หลายวัน ไม่จำเป็นต้องต่อเนื่องกัน)
CREATE TABLE IF NOT EXISTS travel_request_dates (
    request_id   INT UNSIGNED NOT NULL,
    travel_date  DATE NOT NULL,
    PRIMARY KEY (request_id, travel_date),
    CONSTRAINT fk_tdate_request FOREIGN KEY (request_id) REFERENCES travel_requests(id) ON DELETE CASCADE,
    INDEX idx_tdate_date (travel_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS travel_request_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(30) NOT NULL,
    note        VARCHAR(1000) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tlog_request FOREIGN KEY (request_id) REFERENCES travel_requests(id) ON DELETE CASCADE,
    INDEX idx_tlog_request (request_id)
) ENGINE=InnoDB;

-- ===== ขอลา (online leave) =====
CREATE TABLE IF NOT EXISTS leave_staff (
    user_id  INT UNSIGNED PRIMARY KEY,
    CONSTRAINT fk_lstaff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS leave_delegates (
    user_id  INT UNSIGNED PRIMARY KEY,
    CONSTRAINT fk_ldel_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS leave_assignments (
    user_id      INT UNSIGNED PRIMARY KEY,
    reviewer_id  INT UNSIGNED NULL,
    approver_id  INT UNSIGNED NULL,
    CONSTRAINT fk_lassign_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_lassign_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id),
    CONSTRAINT fk_lassign_approver FOREIGN KEY (approver_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- สิทธิ์ลาพักผ่อนรายปีงบประมาณ (สะสม + ประจำปี), ไม่มีแถว = ใช้ค่าเริ่มต้น 10 + 10
CREATE TABLE IF NOT EXISTS leave_balances (
    user_id           INT UNSIGNED NOT NULL,
    fiscal_year       SMALLINT UNSIGNED NOT NULL,
    vacation_carried  DECIMAL(4,1) NOT NULL DEFAULT 10,
    vacation_annual   DECIMAL(4,1) NOT NULL DEFAULT 10,
    PRIMARY KEY (user_id, fiscal_year),
    CONSTRAINT fk_lbal_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- kind = leave: คำขอลา, kind = cancel: คำขอยกเลิกวันลาที่ได้รับอนุมัติแล้ว (อ้างอิง ref_leave_id)
CREATE TABLE IF NOT EXISTS leave_requests (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind                ENUM('leave','cancel') NOT NULL DEFAULT 'leave',
    user_id             INT UNSIGNED NOT NULL,
    leave_type          ENUM('sick','personal','maternity','vacation') NOT NULL,
    ref_leave_id        INT UNSIGNED NULL,
    start_date          DATE NOT NULL,
    end_date            DATE NOT NULL,
    days                DECIMAL(4,1) NOT NULL,
    written_at          VARCHAR(150) NULL,             -- เขียนที่
    last_leave_start    DATE NULL,                     -- ลาครั้งสุดท้าย (เฉพาะลาป่วย)
    last_leave_end      DATE NULL,
    address             VARCHAR(255) NULL,
    phone               VARCHAR(30) NULL,
    reason              VARCHAR(500) NULL,
    skip_reviewer       TINYINT(1) NOT NULL DEFAULT 0,
    reviewer_id         INT UNSIGNED NULL,
    approver_id         INT UNSIGNED NOT NULL,
    handover_id         INT UNSIGNED NULL,
    handover_confirmed  TINYINT(1) NOT NULL DEFAULT 0,
    status              ENUM('submitted','checked','reviewed','approved','rejected','cancelled') NOT NULL DEFAULT 'submitted',
    checker_id          INT UNSIGNED NULL,
    checker_comment     VARCHAR(1000) NULL,
    reviewer_comment    VARCHAR(1000) NULL,
    order_text          VARCHAR(1000) NULL,
    remark              VARCHAR(500) NULL,
    decided_at          DATETIME NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_leave_dates CHECK (end_date >= start_date),
    CONSTRAINT chk_leave_days CHECK (days > 0),
    CONSTRAINT fk_lreq_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_lreq_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id),
    CONSTRAINT fk_lreq_approver FOREIGN KEY (approver_id) REFERENCES users(id),
    CONSTRAINT fk_lreq_checker FOREIGN KEY (checker_id) REFERENCES users(id),
    CONSTRAINT fk_lreq_handover FOREIGN KEY (handover_id) REFERENCES users(id),
    CONSTRAINT fk_lreq_ref FOREIGN KEY (ref_leave_id) REFERENCES leave_requests(id),
    INDEX idx_lreq_user (user_id),
    INDEX idx_lreq_status (status),
    INDEX idx_lreq_dates (start_date, end_date),
    INDEX idx_lreq_ref (ref_leave_id, kind, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS leave_request_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(30) NOT NULL,
    note        VARCHAR(1000) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_llog_request FOREIGN KEY (request_id) REFERENCES leave_requests(id) ON DELETE CASCADE,
    INDEX idx_llog_request (request_id)
) ENGINE=InnoDB;

-- ===== เอกสารแนบ / เอกสารที่สร้างจากระบบ (เก็บไฟล์จริงใน Google Drive หรือ local สำรอง) =====
CREATE TABLE IF NOT EXISTS documents (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module          VARCHAR(30) NOT NULL,            -- booking | vehicle | travel | leave
    ref_id          INT UNSIGNED NOT NULL,           -- id ของคำขอในโมดูลนั้น
    kind            VARCHAR(40) NOT NULL,            -- attachment | odometer_photo | form_pdf | order_pdf | report
    original_name   VARCHAR(255) NOT NULL,
    mime_type       VARCHAR(100) NOT NULL,
    size_bytes      INT UNSIGNED NOT NULL,
    sha256          CHAR(64) NOT NULL,
    storage         ENUM('drive','local') NOT NULL,
    drive_file_id   VARCHAR(128) NULL,
    local_path      VARCHAR(255) NULL,
    sync_status     ENUM('synced','pending','failed') NOT NULL DEFAULT 'pending',
    sync_attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    sync_error      VARCHAR(500) NULL,
    synced_at       DATETIME NULL,
    uploaded_by     INT UNSIGNED NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_doc_user FOREIGN KEY (uploaded_by) REFERENCES users(id),
    INDEX idx_doc_ref (module, ref_id),
    INDEX idx_doc_sync (sync_status)
) ENGINE=InnoDB;


-- ประวัติการอัปโหลด / ดาวน์โหลด / ซิงก์เอกสาร
CREATE TABLE IF NOT EXISTS document_logs (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id  BIGINT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NULL,
    action       VARCHAR(30) NOT NULL,               -- uploaded | generated | downloaded | previewed | synced | sync_failed
    note         VARCHAR(500) NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_dlog_doc FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    INDEX idx_dlog_doc (document_id)
) ENGINE=InnoDB;

-- แคช id โฟลเดอร์ใน Google Drive ตามเส้นทาง เช่น 2570/ลา/LV-00007
CREATE TABLE IF NOT EXISTS drive_folders (
    path       VARCHAR(255) PRIMARY KEY,
    folder_id  VARCHAR(128) NOT NULL
) ENGINE=InnoDB;

-- ===== ตั้งค่าระบบ =====
-- ปีงบประมาณ (พ.ศ.) ไม่มีแถว = คำนวณจาก BUDGET_YEAR_START_MONTH
CREATE TABLE IF NOT EXISTS budget_years (
    fiscal_year  SMALLINT UNSIGNED PRIMARY KEY,
    start_date   DATE NOT NULL,
    end_date     DATE NOT NULL,
    is_current   TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT chk_byear_dates CHECK (end_date > start_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS holidays (
    holiday_date  DATE PRIMARY KEY,
    name          VARCHAR(150) NOT NULL
) ENGINE=InnoDB;

-- ผอ.โรงเรียน และผู้อนุมัติการลาของแต่ละคน (มีแถว = เป็น ผอ.โรงเรียน ไม่ผ่านผู้บังคับบัญชาขั้นต้น)
CREATE TABLE IF NOT EXISTS leave_school_approvers (
    user_id      INT UNSIGNED PRIMARY KEY,
    school_name  VARCHAR(150) NOT NULL,
    approver_id  INT UNSIGNED NOT NULL,
    CONSTRAINT chk_lschool_self CHECK (user_id <> approver_id),
    CONSTRAINT fk_lschool_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_lschool_approver FOREIGN KEY (approver_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- จำกัดการพยายามเข้าสู่ระบบ
CREATE TABLE IF NOT EXISTS login_attempts (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50) NOT NULL,
    ip            VARCHAR(45) NOT NULL,
    attempted_at  DATETIME NOT NULL,
    INDEX idx_login_user (username, ip, attempted_at),
    INDEX idx_login_ip (ip, attempted_at)
) ENGINE=InnoDB;

-- ===== จองห้องประชุม Zoom =====
CREATE TABLE IF NOT EXISTS zoom_accounts (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    host_email  VARCHAR(190) NULL,                -- ผู้ใช้ Zoom ที่เป็นโฮสต์ จำเป็นเมื่อให้ระบบสร้างห้องเอง
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS zoom_bookings (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    account_id    INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    topic         VARCHAR(200) NOT NULL,
    purpose       VARCHAR(100) NOT NULL,
    organization  VARCHAR(150) NOT NULL,
    phone         VARCHAR(30)  NOT NULL,
    line_id       VARCHAR(50)  NOT NULL,
    booking_date  DATE NOT NULL,
    start_time    TIME NOT NULL,
    end_time      TIME NOT NULL,
    status        ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    remark        VARCHAR(500) NULL,
    approved_by   INT UNSIGNED NULL,
    decided_at    DATETIME NULL,
    join_url      VARCHAR(500) NULL,
    meeting_id    VARCHAR(20)  NULL,
    passcode      VARCHAR(50)  NULL,
    is_auto       TINYINT(1)   NOT NULL DEFAULT 0, -- 1 = ระบบสร้างห้องผ่าน API
    host_key      VARCHAR(10)  NULL,               -- key ล่าสุดที่ออกให้การจองนี้ แสดงเฉพาะช่วงประชุม
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_zoom_time CHECK (start_time < end_time),
    CONSTRAINT fk_zoom_account FOREIGN KEY (account_id) REFERENCES zoom_accounts(id),
    CONSTRAINT fk_zoom_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_zoom_approver FOREIGN KEY (approved_by) REFERENCES users(id),
    INDEX idx_zoom_slot (booking_date, status, account_id),
    INDEX idx_zoom_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS zoom_booking_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(30) NOT NULL,
    note        VARCHAR(500) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_zoom_log FOREIGN KEY (booking_id) REFERENCES zoom_bookings(id) ON DELETE CASCADE,
    INDEX idx_zoom_log (booking_id)
) ENGINE=InnoDB;
