<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Core\Storage\DocumentStorage;
use App\Models\DriveFolder;
use Google\Client;
use Google\Http\MediaFileUpload;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Exception as DriveException;
use GuzzleHttp\Client as HttpClient;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * Google Drive v3 through a service account. Files stay private: this class never
 * creates sharing permissions, users download through the application only.
 */
final class GoogleDriveStorage implements DocumentStorage
{
    private const FOLDER_MIME = 'application/vnd.google-apps.folder';
    private const RESUMABLE_FROM = 5 * 1024 * 1024;
    private const CHUNK = 1024 * 1024;

    public function __construct(private readonly Drive $drive, private readonly string $rootFolderId)
    {
    }

    /** @param array<string, mixed> $config  config('documents') */
    public static function fromConfig(array $config): self
    {
        $key = (string) $config['credentials'];
        if ($key === '' || !is_readable($key) || (string) $config['root_folder'] === '') {
            throw new RuntimeException('Google Drive is not configured (credentials or root folder)');
        }
        $client = new Client();
        $client->setAuthConfig($key);
        $client->setScopes([Drive::DRIVE]);
        if ((string) $config['impersonate'] !== '') {
            $client->setSubject((string) $config['impersonate']);
        }
        // Short timeouts: a Drive outage must not hold up the person submitting a form.
        $client->setHttpClient(new HttpClient([
            'base_uri' => Client::API_BASE_PATH, 'http_errors' => false, 'connect_timeout' => 5, 'timeout' => 30,
        ]));
        return new self(new Drive($client), (string) $config['root_folder']);
    }

    public function put(string $localTmp, string $name, string $mime, string $folderPath): string
    {
        try {
            return $this->upload($localTmp, $name, $mime, $this->folderId($folderPath));
        } catch (DriveException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
            // A cached folder was removed in Drive: forget the path and build it again once.
            DriveFolder::forget($folderPath);
            return $this->upload($localTmp, $name, $mime, $this->folderId($folderPath));
        }
    }

    public function get(string $fileId): string
    {
        $response = $this->drive->files->get($fileId, ['alt' => 'media', 'supportsAllDrives' => true]);
        return (string) $response->getBody();
    }

    public function delete(string $fileId): void
    {
        $this->drive->files->delete($fileId, ['supportsAllDrives' => true]);
    }

    private function upload(string $path, string $name, string $mime, string $folderId): string
    {
        $size = (int) filesize($path);
        $meta = new DriveFile(['name' => $name, 'parents' => [$folderId]]);
        $options = ['fields' => 'id,size,sha256Checksum', 'supportsAllDrives' => true];

        $file = $size >= self::RESUMABLE_FROM
            ? $this->uploadResumable($path, $size, $mime, $meta, $options)
            : $this->drive->files->create($meta, $options + [
                'data' => file_get_contents($path), 'mimeType' => $mime, 'uploadType' => 'multipart',
            ]);

        $remote = (string) $file->getSha256Checksum();
        if ((int) $file->getSize() !== $size || ($remote !== '' && !hash_equals((string) hash_file('sha256', $path), $remote))) {
            $this->delete((string) $file->getId());
            throw new RuntimeException('Uploaded file does not match the original (checksum)');
        }
        return (string) $file->getId();
    }

    /** @param array<string, mixed> $options */
    private function uploadResumable(string $path, int $size, string $mime, DriveFile $meta, array $options): DriveFile
    {
        $client = $this->drive->getClient();
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot read document file');
        }
        $client->setDefer(true);
        try {
            $request = $this->drive->files->create($meta, $options);
            if (!$request instanceof RequestInterface) {
                throw new RuntimeException('Unexpected Drive request');
            }
            $media = new MediaFileUpload($client, $request, $mime, '', true, self::CHUNK);
            $media->setFileSize($size);
            $result = false;
            while ($result === false && !feof($handle)) {
                $result = $media->nextChunk((string) stream_get_contents($handle, self::CHUNK));
            }
        } finally {
            $client->setDefer(false);
            fclose($handle);
        }
        if (!$result instanceof DriveFile) {
            throw new RuntimeException('Resumable upload did not complete');
        }
        return $result;
    }

    /** Resolve "2570/ลา/LV-00007" under the root folder, creating missing levels. */
    private function folderId(string $path): string
    {
        $parent = $this->rootFolderId;
        $walked = '';
        foreach (explode('/', $path) as $name) {
            $walked = ltrim($walked . '/' . $name, '/');
            $id = DriveFolder::find($walked);
            if ($id === null) {
                $id = $this->findFolder($name, $parent) ?? $this->createFolder($name, $parent);
                DriveFolder::remember($walked, $id);
            }
            $parent = $id;
        }
        return $parent;
    }

    private function findFolder(string $name, string $parent): ?string
    {
        $quote = static fn (string $v): string => str_replace(['\\', "'"], ['\\\\', "\\'"], $v);
        $list = $this->drive->files->listFiles([
            'q' => sprintf(
                "name = '%s' and '%s' in parents and mimeType = '%s' and trashed = false",
                $quote($name), $quote($parent), self::FOLDER_MIME,
            ),
            'fields' => 'files(id)', 'pageSize' => 1,
            'supportsAllDrives' => true, 'includeItemsFromAllDrives' => true,
        ]);
        $files = $list->getFiles();
        return $files === [] ? null : (string) $files[0]->getId();
    }

    private function createFolder(string $name, string $parent): string
    {
        $folder = $this->drive->files->create(
            new DriveFile(['name' => $name, 'parents' => [$parent], 'mimeType' => self::FOLDER_MIME]),
            ['fields' => 'id', 'supportsAllDrives' => true],
        );
        return (string) $folder->getId();
    }
}
