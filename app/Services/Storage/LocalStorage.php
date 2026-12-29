<?php

declare(strict_types=1);

namespace App\Services\Storage;

use App\Core\Storage\DocumentStorage;
use RuntimeException;

/** Files under storage/documents (outside public/). The id is the random stored name. */
final class LocalStorage implements DocumentStorage
{
    public function __construct(private readonly string $dir)
    {
    }

    public function put(string $localTmp, string $name, string $mime, string $folderPath): string
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new RuntimeException('Cannot create document directory');
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $id = bin2hex(random_bytes(16)) . '.' . (preg_match('/^[a-z0-9]{2,5}$/', $ext) === 1 ? $ext : 'bin');
        if (!copy($localTmp, $this->dir . '/' . $id)) {
            throw new RuntimeException('Cannot write document file');
        }
        return $id;
    }

    public function get(string $fileId): string
    {
        $path = $this->path($fileId);
        $data = $path === null ? false : file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException('Document file is missing');
        }
        return $data;
    }

    public function delete(string $fileId): void
    {
        $path = $this->path($fileId);
        if ($path !== null) {
            unlink($path);
        }
    }

    /** Full path, or null when the id is not one we issued or the file is gone. */
    public function path(string $fileId): ?string
    {
        if (preg_match('/^[a-f0-9]{32}\.[a-z0-9]{2,5}$/', $fileId) !== 1) {
            return null;
        }
        $path = $this->dir . '/' . $fileId;
        return is_file($path) ? $path : null;
    }
}
