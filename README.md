# ระบบงานสำนักงาน (PHP MVC)

สำนักงานเขตพื้นที่การศึกษามัธยมศึกษามหาสารคาม
จองห้องประชุม · จอง Zoom · ขอใช้ยานพาหนะ · ขออนุญาตไปราชการ · ขอลาออนไลน์ · เก็บเอกสารใน Google Drive

กฎการเขียนโค้ดและการออกแบบอยู่ใน `DEVELOPMENT_PLAN.md` อ่านก่อนแก้โค้ด

## เทคโนโลยี
- PHP 8.4 ขึ้นไป (พัฒนาบน 8.5) ต้องมี extension `pdo_mysql mbstring gd zip intl fileinfo`
- MySQL 8 หรือ MariaDB 10.11 (ทดสอบบน MariaDB 10.11 เท่านั้น)
- Bootstrap 5, Tailwind, jQuery, DataTables, Chart.js, SweetAlert2 (โหลดจาก CDN)
- PHPMailer, mPDF, PhpSpreadsheet, google/apiclient (เฉพาะ Drive)

## ติดตั้ง
1. `composer install --no-dev --optimize-autoloader` (เครื่องพัฒนาไม่ต้องใส่ `--no-dev`)
2. คัดลอก `.env.example` เป็น `.env` แล้วกำหนดฐานข้อมูล, SMTP และ `APP_URL`
3. `mysql -u root -p < database/schema.sql`
4. ข้อมูลตัวอย่าง (เฉพาะเครื่องทดสอบ): `php database/seed.php` **ลบข้อมูลเดิมทั้งหมด** และไม่ยอมรันเมื่อ `APP_ENV=production`
5. ให้ผู้ใช้ของเว็บเซิร์ฟเวอร์เขียน `storage/` ได้
6. ตั้ง Document Root ไปที่ `public/` ถ้าวางทั้งโปรเจกต์ไว้ใน htdocs ต้องเปิด `mod_rewrite` และ `AllowOverride All` เพราะ `.htaccess` ที่รากเป็นตัวกันไม่ให้เปิด `.env` และ `storage/` จากเว็บ

บัญชีตัวอย่าง: `officer` `requester` `reviewer` `director` `deputy` `school` รหัสผ่าน `Password123!` ระบบบังคับเปลี่ยนเมื่อเข้าครั้งแรก

อัปเกรดฐานข้อมูลเดิม: รัน `database/schema.sql` ซ้ำได้ (สร้างเฉพาะตารางที่ยังไม่มี) แล้วรัน `php bin/migrate-users.php`

## ผู้ใช้งานและการเข้าสู่ระบบ
เจ้าหน้าที่ระบบจัดการบัญชีที่เมนู "ผู้ใช้งาน" (`/settings/users`) แต่ละบัญชีเข้าได้ด้วยรหัสผ่าน ThaID หรือทั้งสองแบบ
- บัญชีใหม่และการรีเซ็ตรหัสผ่านได้รหัสผ่านชั่วคราวที่แสดงครั้งเดียว และต้องเปลี่ยนเมื่อเข้าครั้งแรก
- บัญชีลบไม่ได้ ให้ปิดใช้งานแทน เพราะคำขอและประวัติอ้างถึงบัญชีอยู่
- การรีเซ็ตรหัสผ่าน เปลี่ยน ThaID หรือปิดบัญชี ทำให้ผู้ใช้ออกจากระบบทุกเครื่อง
- ระบบไม่สร้างบัญชีให้เองเมื่อเข้าด้วย ThaID ต้องกรอกเลขประจำตัวประชาชนในบัญชีก่อน

### เปิดใช้ ThaID
1. ขอ Client ID และ Client Secret จากกรมการปกครอง โดยลงทะเบียน callback เป็น `{APP_URL}/auth/thaid/callback` (ต้องตรงทุกตัวอักษร)
2. ตั้ง `THAID_CLIENT_ID`, `THAID_CLIENT_SECRET`, `THAID_PID_KEY` ใน `.env` แล้วตั้ง `THAID_ENABLED=true` ปุ่ม ThaID จะแสดงเมื่อค่าครบ
3. เซิร์ฟเวอร์ต้องเรียก `https://imauth.bora.dopa.go.th` ได้

ฐานข้อมูลเก็บเลขประจำตัวประชาชนเป็น HMAC กับ 4 หลักท้ายเท่านั้น **สำรอง `THAID_PID_KEY` แยกไว้** ถ้าหายหรือเปลี่ยน ต้องผูก ThaID ใหม่ทุกคน (`bin/backup.php` ไม่ได้สำรอง `.env`)

## จอง Zoom
เจ้าหน้าที่ระบบเพิ่มบัญชี Zoom ที่ "ตั้งค่า Zoom" (`/zoom/settings`) ก่อน ผู้ใช้จึงจะจองได้ 1 รายการจัดประชุมได้ครั้งละ 1 ห้อง ระบบเลือกบัญชีที่ว่างให้
- ไม่เปิด API: อนุมัติแล้วเจ้าหน้าที่วางลิงก์เข้าร่วม ระบบส่งอีเมลให้ผู้จอง
- เปิด API: อนุมัติแล้วระบบสร้างห้องและส่งลิงก์เอง ถ้า Zoom ไม่ตอบ คำขอยังเป็นอนุมัติ และกดสร้างใหม่หรือวางลิงก์เองได้ ยกเลิกการจองแล้วระบบลบห้องให้
- ลิงก์และรหัสผ่านเห็นเฉพาะผู้จองกับเจ้าหน้าที่ระบบ ระบบไม่เก็บลิงก์เริ่มประชุมของโฮสต์

### ให้ระบบสร้างห้องเอง
1. ผู้ดูแลบัญชี Zoom เข้า Zoom App Marketplace > Developers > Build an app เลือก **Server-to-Server OAuth app**
2. เพิ่ม scope `meeting:write:meeting:admin` และ `meeting:delete:meeting:admin` แล้วกด Activate (ต้องมีสิทธิ์ระดับผู้ดูแล)
3. ใส่ `ZOOM_ACCOUNT_ID`, `ZOOM_CLIENT_ID`, `ZOOM_CLIENT_SECRET` ใน `.env` แล้วตั้ง `ZOOM_ENABLED=true`
4. ใส่อีเมลโฮสต์ของแต่ละบัญชีที่ "ตั้งค่า Zoom" (ต้องเป็นผู้ใช้ในบัญชี Zoom เดียวกัน) แล้วกด "ทดสอบการเชื่อมต่อ"
5. เซิร์ฟเวอร์ต้องเรียก `https://zoom.us` และ `https://api.zoom.us` ได้

ค่าเริ่มต้น `ZOOM_WAITING_ROOM=false` ให้ผู้เข้าประชุมเริ่มได้โดยไม่ต้องมีโฮสต์ ถ้าตั้งเป็น `true` ต้องมีคนเข้าด้วยบัญชีโฮสต์เพื่อรับผู้เข้าประชุม

### ก่อนขึ้นระบบจริง
- `APP_ENV=production`, `APP_DEBUG=false`, ใช้ HTTPS (cookie จะเป็น `Secure`)
- เปลี่ยนผู้ใช้ฐานข้อมูลจาก `root` เป็นบัญชีเฉพาะที่มีรหัสผ่าน
- ตั้งค่าในหัวข้อ "ค่าที่ต้องยืนยันก่อนใช้จริง"

## งานตามเวลา (cron)
```
*/10 * * * * php /path/to/app/bin/sync-documents.php >> /path/to/app/storage/logs/cron.log 2>&1
30 1 * * *   php /path/to/app/bin/backup.php >> /path/to/app/storage/logs/cron.log 2>&1
```
ให้รันด้วยผู้ใช้ที่อ่านและเขียน `storage/` ได้

| สคริปต์ | หน้าที่ |
|---|---|
| `bin/sync-documents.php` | ส่งเอกสารที่ค้างขึ้น Drive ครบ 5 ครั้งแล้วยังไม่ได้จะเป็น `failed` และแจ้งเจ้าหน้าที่ระบบ สั่งลองใหม่ด้วย `--retry-failed` |
| `bin/backup.php` | สำรองฐานข้อมูลและไฟล์ใน `storage/` ไปที่ `BACKUP_DIR` เก็บไว้ `BACKUP_KEEP_DAYS` วัน ต้องคัดลอกไปเก็บเครื่องอื่นด้วย |
| `bin/migrate-users.php` | รันครั้งเดียวเมื่ออัปเกรด เพิ่มคอลัมน์ ThaID และเวลาเข้าระบบในตาราง `users` |
| `bin/migrate-attachments.php` | รันครั้งเดียวเมื่ออัปเกรดจากรุ่นเก่า ย้ายไฟล์แนบไปราชการเข้า `documents` |

กู้คืน: `gunzip -c db-*.sql.gz | mysql ชื่อฐานข้อมูล` แล้วแตก `documents-*.tar.gz` ลงใน `storage/`

## Google Drive
ค่าเริ่มต้นเก็บเอกสารในเครื่อง (`DOCUMENT_STORAGE=local`) เมื่อเปิดใช้ Drive:
1. สร้าง Service Account, เปิด Drive API และวางไฟล์กุญแจ JSON **นอก web root**
2. สร้างโฟลเดอร์รากใน Shared Drive ของ Google Workspace แล้วเพิ่มอีเมลของ Service Account เป็นผู้มีสิทธิ์แก้ไข
   โฟลเดอร์ใน My Drive ของ Gmail ธรรมดามักใช้ไม่ได้ เพราะ Service Account ไม่มีพื้นที่เก็บของตัวเอง ถ้าไม่มี Shared Drive ให้ใช้ `GOOGLE_DRIVE_IMPERSONATE` (ต้องเป็น Workspace)
3. ตั้ง `DOCUMENT_STORAGE=drive`, `GOOGLE_DRIVE_ENABLED=true`, `GOOGLE_SERVICE_ACCOUNT_JSON`, `GOOGLE_DRIVE_ROOT_FOLDER_ID`
4. รัน `php bin/sync-documents.php` เอกสารที่เก็บในเครื่องอยู่เดิมจะถูกส่งขึ้นไปด้วย

ไฟล์บันทึกในเครื่องก่อนเสมอ ถ้า Drive ล่มผู้ใช้ยังยื่นคำขอได้ ผู้ใช้ดาวน์โหลดผ่าน `/documents/{id}` ซึ่งตรวจสิทธิ์ทุกครั้ง ไม่มีลิงก์สาธารณะ

## ค่าที่ต้องยืนยันก่อนใช้จริง

| เรื่อง | ตั้งที่ | ค่าเริ่มต้น |
|---|---|---|
| ปีงบประมาณ | เมนู "ปีงบประมาณ" หรือ `BUDGET_YEAR_START_MONTH` | เริ่ม 1 ตุลาคม |
| วันหยุดราชการ | เมนู "วันหยุดราชการ" | ต้องนำเข้าเอง แก้ภายหลังไม่คำนวณใบลาที่ยื่นแล้วใหม่ |
| ผู้อนุมัติของ ผอ.โรงเรียน | ตั้งค่าการลา > ผู้อนุมัติ ผอ.โรงเรียน | ไม่มี |
| วันลาพักผ่อนสะสม/ประจำปี | ตั้งค่าการลา > วันลาสะสม, `LEAVE_VACATION_*` | 10 + 10 |
| เพดานวันลาคลอด | `LEAVE_MATERNITY_MAX_WORKDAYS`, `LEAVE_MATERNITY_MAX_CALENDAR_DAYS` | 60 วันทำการ / 120 วันปฏิทิน |
| เวลาครึ่งเช้า / ครึ่งบ่าย / เต็มวัน (ห้องและรถ) | `PERIOD_MORNING`, `PERIOD_AFTERNOON`, `PERIOD_FULL` | 08:30-12:00 / 13:00-16:30 / 08:30-16:30 |
| ตัวเลือก "ใช้ Zoom สำหรับ" และช่วงเวลาที่จองได้ | `config/zoom.php` | 6 ตัวเลือก / 07.00–21.00 น. |
| แจ้งอีเมลทุกขั้นตอน | `MAIL_NOTIFY_STAGES` | เฉพาะผลสุดท้าย |

## โครงสร้าง
```
app/Core/         Router, Auth, Csrf, Validator, Database, Storage/DocumentStorage
app/Controllers/  รับ input แล้วเรียก Service
app/Services/     กฎธุรกิจ, อีเมล, PDF/Excel, เอกสาร, Storage/{Local,GoogleDrive}Storage
app/Models/       SQL ทั้งหมด
views/            หน้าจอ และ pdf/ สำหรับ mPDF
config/routes.php เส้นทางและสิทธิ์ทั้งหมด
bin/              งานตามเวลา    database/  schema และ seed    tests/  ชุดทดสอบ
```

## ลำดับการพิจารณา
เจ้าหน้าที่ตรวจสอบ → ผู้บังคับบัญชาขั้นต้น → ผู้อนุมัติ (ยานพาหนะ ไปราชการ ลา)
- ทุกขั้นตรวจสิทธิ์จากฐานข้อมูล ผู้ขอพิจารณาคำขอตนเองไม่ได้ และการไม่อนุมัติต้องมีเหตุผล
- เมื่ออนุมัติ ระบบสร้าง PDF แบบฟอร์มและคำสั่ง (ไปราชการ ลา) เก็บเป็นเอกสารของคำขอ
- ลา: นับเฉพาะวันทำการ ลาข้ามปีงบประมาณนับในปีที่เริ่มลา ส่วนลาพักผ่อนข้ามปีต้องแยกใบ

## ความปลอดภัย
- PDO prepared statements, `e()` ทุกจุดที่แสดงผล, CSRF ทุก POST, CSP ไม่อนุญาต inline script
- เข้าสู่ระบบผิดเกิน 5 ครั้งต่อผู้ใช้และ IP (50 ครั้งต่อ IP) ใน 15 นาทีถูกพักชั่วคราว
- cookie `HttpOnly`, `SameSite=Lax`, `Secure` บน HTTPS
- ไฟล์อัปโหลดตรวจ MIME จริง ตั้งชื่อสุ่ม เก็บนอก `public/` และบันทึกประวัติการดาวน์โหลดใน `document_logs`

## ทดสอบ
`tests/run.sh` รัน lint, ตรวจ JS, smoke และ PHPUnit พร้อมกัน ใช้ฐานข้อมูล `room_booking_test_*` แยกต่างหากและลบทิ้งเมื่อจบ (ต้องติดตั้ง dependency แบบ dev)
