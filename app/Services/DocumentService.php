<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Storage\DocumentStorage;
use App\Models\Booking;
use App\Models\BudgetYear;
use App\Models\Document;
use App\Models\LeaveRequest;
use App\Models\TravelRequest;
use App\Models\User;
use App\Models\VehiclePermission;
use App\Models\VehicleRequest;
use App\Services\Storage\GoogleDriveStorage;
use App\Services\Storage\LocalStorage;
use finfo;
use RuntimeException;
use Throwable;

/**
 * The only entry point for request documents. Files are written to local storage first,
 * inside the request's transaction, with sync_status = pending. After the commit sync()
 * moves them to Drive; whatever fails stays pending for bin/sync-documents.php.
 */
final class DocumentService
{
    private const MIME_EXT = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    private const FOLDERS = ['travel' => 'ไปราชการ', 'leave' => 'ลา', 'vehicle' => 'ยานพาหนะ', 'booking' => 'ห้องประชุม'];

    /** Set after one Drive failure so the rest of the web request does not wait for more timeouts. */
    private static bool $driveDown = false;

    private readonly LocalStorage $local;

    public function __construct(private ?DocumentStorage $drive = null)
    {
        $this->local = new LocalStorage((string) config('documents.local_dir'));
    }

    /**
     * Check one uploaded file (real MIME type, size). Nothing is stored yet.
     * @param array<string, mixed> $file  entry of $_FILES
     * @return array{ok: bool, file: ?array{tmp: string, name: string, mime: string}, error?: string}
     */
    public static function check(array $file, bool $imagesOnly = false): array
    {
        $fail = static fn (string $m): array => ['ok' => false, 'file' => null, 'error' => $m];
        $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        $max = (int) config('documents.max_mb');
        if ($code === UPLOAD_ERR_NO_FILE) {
            return ['ok' => true, 'file' => null];
        }
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > $max * 1024 * 1024) {
            return $fail("ไฟล์ต้องมีขนาดไม่เกิน {$max} MB");
        }
        if ($code !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
            return $fail('อัปโหลดไฟล์ไม่สำเร็จ');
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::MIME_EXT[$mime]) || ($imagesOnly && $mime === 'application/pdf')) {
            return $fail($imagesOnly ? 'รองรับเฉพาะรูป JPG และ PNG' : 'รองรับเฉพาะไฟล์ PDF, JPG และ PNG');
        }
        return ['ok' => true, 'file' => ['tmp' => $file['tmp_name'], 'name' => self::cleanName((string) ($file['name'] ?? '')), 'mime' => $mime]];
    }

    /**
     * Store a checked file locally and record it. Safe inside a transaction.
     * @param array{tmp: string, name: string, mime: string} $file
     */
    public function attach(array $file, string $module, int $refId, string $kind, ?int $userId): int
    {
        if (!isset(self::FOLDERS[$module], Document::KIND_LABELS[$kind], self::MIME_EXT[$file['mime']])) {
            throw new RuntimeException('Unsupported document');
        }
        $path = $this->local->put($file['tmp'], 'x.' . self::MIME_EXT[$file['mime']], $file['mime'], '');
        try {
            $id = Document::insert([
                'module' => $module, 'ref_id' => $refId, 'kind' => $kind,
                'original_name' => $file['name'], 'mime_type' => $file['mime'],
                'size_bytes' => (int) filesize($file['tmp']), 'sha256' => (string) hash_file('sha256', $file['tmp']),
                'storage' => 'local', 'local_path' => $path, 'uploaded_by' => $userId,
            ]);
            Document::log($id, $userId, $kind === 'form_pdf' || $kind === 'order_pdf' ? 'generated' : 'uploaded');
            return $id;
        } catch (Throwable $e) {
            $this->local->delete($path);
            throw $e;
        }
    }

    /** Record a PDF produced by the system. */
    public function attachGenerated(string $contents, string $name, string $module, int $refId, string $kind, ?int $userId): int
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'doc');
        try {
            file_put_contents($tmp, $contents);
            return $this->attach(['tmp' => $tmp, 'name' => $name, 'mime' => 'application/pdf'], $module, $refId, $kind, $userId);
        } finally {
            unlink($tmp);
        }
    }

    /** After the commit: try to move a request's pending files to Drive now. Never throws. */
    public function syncRequest(string $module, int $refId): void
    {
        if (config('documents.storage') !== 'drive') {
            return;
        }
        foreach (Document::forRequest($module, $refId) as $doc) {
            if ($doc['sync_status'] === 'pending' && !self::$driveDown) {
                self::$driveDown = !$this->sync($doc);
            }
        }
    }

    /** Move one local document to Drive. Returns false when it stays local. */
    public function sync(array $doc): bool
    {
        $id = (int) $doc['id'];
        try {
            $path = $this->local->path((string) $doc['local_path']);
            if ($path === null || !hash_equals((string) $doc['sha256'], (string) hash_file('sha256', $path))) {
                throw new RuntimeException('Local file is missing or does not match its sha256');
            }
            $fileId = $this->drive()->put($path, $this->driveName($doc), (string) $doc['mime_type'], $this->folderPath($doc));
            Document::markSynced($id, $fileId);
            Document::log($id, null, 'synced');
            $this->local->delete((string) $doc['local_path']);
            return true;
        } catch (Throwable $e) {
            error_log("[documents] sync #{$id}: " . $e->getMessage());
            if (Document::markFailedAttempt($id, $e->getMessage(), (int) config('documents.max_attempts'))) {
                Document::log($id, null, 'sync_failed', $e->getMessage());
                (new MailService())->documentSyncFailed($doc, $this->requestNo($doc));
            }
            return false;
        }
    }

    public function contents(array $doc): string
    {
        $data = $doc['storage'] === 'drive'
            ? $this->drive()->get((string) $doc['drive_file_id'])
            : $this->local->get((string) $doc['local_path']);
        if (!hash_equals((string) $doc['sha256'], hash('sha256', $data))) {
            throw new RuntimeException("Document #{$doc['id']} failed its sha256 check");
        }
        return $data;
    }

    /** Same rule as the request the document belongs to. */
    public static function canView(array $doc, User $user): bool
    {
        $id = (int) $doc['ref_id'];
        switch ($doc['module']) {
            case 'travel':
                $req = TravelRequest::find($id);
                return $req !== null && TravelService::canView($req, $user);
            case 'leave':
                $req = LeaveRequest::find($id);
                return $req !== null && LeaveService::canView($req, $user);
            case 'vehicle':
                $req = VehicleRequest::find($id);
                return $req !== null && ((int) $req['user_id'] === $user->id || VehiclePermission::isStaff($user));
            case 'booking':
                $req = Booking::find($id);
                return $req !== null && ($req['user_id'] === $user->id || $user->role === 'officer');
            default:
                return false;
        }
    }

    /** {เลขที่}_{kind}_{yyyymmdd-HHMMSS}_{random6}.{ext}: no personal names on Drive. */
    private function driveName(array $doc): string
    {
        return sprintf(
            '%s_%s_%s_%s.%s',
            $this->requestNo($doc), $doc['kind'], date('Ymd-His', (int) strtotime((string) $doc['created_at'])),
            bin2hex(random_bytes(3)), self::MIME_EXT[$doc['mime_type']] ?? 'bin',
        );
    }

    private function folderPath(array $doc): string
    {
        $year = BudgetYear::forDate(substr((string) $doc['created_at'], 0, 10))['year'];
        return $year . '/' . self::FOLDERS[$doc['module']] . '/' . $this->requestNo($doc);
    }

    private function requestNo(array $doc): string
    {
        $id = (int) $doc['ref_id'];
        return match ($doc['module']) {
            'travel'  => travel_no($id),
            'leave'   => leave_no($id),
            'vehicle' => request_no($id),
            default   => booking_no($id),
        };
    }

    private function drive(): DocumentStorage
    {
        return $this->drive ??= GoogleDriveStorage::fromConfig((array) config('documents'));
    }

    private static function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[^\p{L}\p{M}\p{N} ._()-]/u', '_', basename($name)));
        return $name === '' ? 'attachment' : mb_substr($name, -200);
    }
}
