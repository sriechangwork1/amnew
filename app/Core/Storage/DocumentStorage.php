<?php

declare(strict_types=1);

namespace App\Core\Storage;

/** Where document bytes live. Only DocumentService talks to implementations. */
interface DocumentStorage
{
    /** Store a file and return its id in this storage. Throws on failure. */
    public function put(string $localTmp, string $name, string $mime, string $folderPath): string;

    /** File contents. Throws when the file cannot be read. */
    public function get(string $fileId): string;

    public function delete(string $fileId): void;
}
