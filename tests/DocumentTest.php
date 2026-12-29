<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Storage\DocumentStorage;
use App\Models\Document;
use App\Models\DriveFolder;
use App\Services\DocumentService;
use App\Services\Storage\GoogleDriveStorage;
use App\Services\TravelService;
use Google\Client;
use Google\Service\Drive;
use GuzzleHttp\Client as Http;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use RuntimeException;

final class DocumentTest extends DatabaseTestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $sent = [];

    /** Drive answers from a script; no network. @param Response[] $responses */
    private function drive(array $responses): GoogleDriveStorage
    {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));
        $client = new Client();
        $client->setAccessToken(['access_token' => 'test', 'expires_in' => 3600, 'created' => time()]);
        $client->setHttpClient(new Http(['handler' => $stack, 'http_errors' => false, 'base_uri' => Client::API_BASE_PATH]));
        return new GoogleDriveStorage(new Drive($client), 'ROOT');
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($data));
    }

    private function travelDocument(): array
    {
        $r = (new TravelService())->create([
            'subject' => 'ประชุม', 'destination' => 'กรุงเทพฯ', 'vehicle' => null, 'skip_reviewer' => false, 'approver_override' => null,
            'dates' => ['2027-02-01'], 'attachment' => $this->pdfFile('ชื่อบุคคลลับ.pdf'),
        ], $this->u['requester']);
        $this->assertOk($r);
        return Document::forRequest('travel', $r['id'])[0];
    }

    private function localFile(array $doc): string
    {
        return config('documents.local_dir') . '/' . $doc['local_path'];
    }

    public function testSyncMovesFileIntoFolderStructure(): void
    {
        $doc = $this->travelDocument();
        $path = $this->localFile($doc);
        $this->assertFileExists($path);
        $data = (string) file_get_contents($path);
        $drive = $this->drive([
            self::json(['files' => [['id' => 'YEAR']]]),                                   // 2570 already exists
            self::json(['files' => []]), self::json(['id' => 'MODULE']),                   // ไปราชการ is created
            self::json(['files' => []]), self::json(['id' => 'REQUEST']),                  // TR-xxxxx is created
            self::json(['id' => 'FILE', 'size' => (string) strlen($data), 'sha256Checksum' => $doc['sha256']]),
            new Response(200, ['Content-Type' => 'application/pdf'], $data),
        ]);
        $service = new DocumentService($drive);
        $this->assertTrue($service->sync($doc));

        $doc = Document::find((int) $doc['id']);
        $this->assertSame(['drive', 'synced', 'FILE', null], [$doc['storage'], $doc['sync_status'], $doc['drive_file_id'], $doc['local_path']]);
        $this->assertFileDoesNotExist($path);
        $year = (int) date('n') >= 10 ? (int) date('Y') + 544 : (int) date('Y') + 543;
        $this->assertSame('REQUEST', DriveFolder::find($year . '/ไปราชการ/' . travel_no((int) $doc['ref_id'])));

        $upload = (string) $this->sent[5]['request']->getBody();
        $this->assertStringContainsString('"parents":["REQUEST"]', $upload);
        $this->assertMatchesRegularExpression('/"name":"TR-\d{5}_attachment_\d{8}-\d{6}_[0-9a-f]{6}\.pdf"/', $upload);
        $this->assertStringNotContainsString('บุคคลลับ', $upload . json_encode($upload));
        foreach ($this->sent as $call) {
            $this->assertStringNotContainsString('permissions', (string) $call['request']->getUri());
            $this->assertStringContainsString('supportsAllDrives=true', (string) $call['request']->getUri());
        }
        $this->assertSame($data, $service->contents($doc));
    }

    public function testCorruptUploadIsRemovedAndRetriedLater(): void
    {
        $doc = $this->travelDocument();
        $drive = $this->drive([
            self::json(['files' => [['id' => 'A']]]), self::json(['files' => [['id' => 'B']]]), self::json(['files' => [['id' => 'C']]]),
            self::json(['id' => 'BAD', 'size' => (string) $doc['size_bytes'], 'sha256Checksum' => str_repeat('0', 64)]),
            new Response(204),
        ]);
        $this->assertFalse((new DocumentService($drive))->sync($doc));
        $this->assertSame('DELETE', $this->sent[4]['request']->getMethod());
        $this->assertSame('pending', Document::find((int) $doc['id'])['sync_status']);
        $this->assertFileExists($this->localFile($doc));
    }

    public function testStaleFolderCacheIsRebuilt(): void
    {
        $doc = $this->travelDocument();
        $notFound = self::json(['error' => ['code' => 404, 'message' => 'File not found']], 404);
        $found = static fn (): Response => self::json(['files' => [['id' => 'NEW']]]);
        DriveFolder::remember('x/y', 'GONE');
        DriveFolder::remember('x', 'GONE');
        $id = $this->drive([$notFound, $found(), $found(), self::json(['id' => 'OK', 'size' => (string) $doc['size_bytes'], 'sha256Checksum' => $doc['sha256']])])
            ->put($this->localFile($doc), 'a.pdf', 'application/pdf', 'x/y');
        $this->assertSame('OK', $id);
        $this->assertSame('NEW', DriveFolder::find('x/y'));
    }

    public function testLargeFileUsesResumableUpload(): void
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'big');
        file_put_contents($tmp, str_repeat('0123456789abcdef', 5 * 65536 + 100)); // just over 5 MB
        DriveFolder::remember('big', 'FOLDER');
        $size = (int) filesize($tmp);
        $progress = array_map(static fn (int $i): Response => new Response(308, ['Range' => 'bytes=0-' . ($i * 1048576 - 1)]), range(1, 5));
        $drive = $this->drive([
            new Response(200, ['Location' => 'https://www.googleapis.com/upload/session']), ...$progress,
            self::json(['id' => 'BIG', 'size' => (string) $size, 'sha256Checksum' => hash_file('sha256', $tmp)]),
        ]);
        $this->assertSame('BIG', $drive->put($tmp, 'big.pdf', 'application/pdf', 'big'));
        $this->assertStringContainsString('uploadType=resumable', (string) $this->sent[0]['request']->getUri());
        unlink($tmp);
    }

    public function testFiveFailuresMarkTheDocumentFailedAndKeepTheFile(): void
    {
        $doc = $this->travelDocument();
        $broken = new class implements DocumentStorage {
            public function put(string $localTmp, string $name, string $mime, string $folderPath): string
            {
                throw new RuntimeException('Drive is down');
            }
            public function get(string $fileId): string
            {
                throw new RuntimeException('Drive is down');
            }
            public function delete(string $fileId): void
            {
            }
        };
        $service = new DocumentService($broken);
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame('pending', Document::find((int) $doc['id'])['sync_status'], "before attempt {$i}");
            $this->assertFalse($service->sync($doc));
        }
        $doc = Document::find((int) $doc['id']);
        $this->assertSame(['failed', 5, 'Drive is down'], [$doc['sync_status'], (int) $doc['sync_attempts'], $doc['sync_error']]);
        $this->assertNotSame('', $service->contents($doc), 'still readable from local storage');
        $this->assertGreaterThan(0, Document::retryFailed());
        $this->assertSame('pending', Document::find((int) $doc['id'])['sync_status']);
    }

    public function testChecksumIsVerifiedOnRead(): void
    {
        $doc = $this->travelDocument();
        file_put_contents($this->localFile($doc), 'tampered');
        $this->expectExceptionMessage('sha256');
        (new DocumentService())->contents($doc);
    }

    public function testVisibilityFollowsTheRequest(): void
    {
        $doc = $this->travelDocument();
        $this->assertTrue(DocumentService::canView($doc, $this->u['requester']));
        $this->assertTrue(DocumentService::canView($doc, $this->u['reviewer']));
        $this->assertFalse(DocumentService::canView($doc, $this->u['other']));
        $this->assertFalse(DocumentService::canView(['module' => 'unknown'] + $doc, $this->u['officer']));
    }

    public function testDriveModeNeedsBothSettings(): void
    {
        $this->assertSame('local', App::config('documents.storage'));
        $this->expectExceptionMessage('not configured');
        GoogleDriveStorage::fromConfig(['credentials' => '', 'root_folder' => '', 'impersonate' => '']);
    }
}
