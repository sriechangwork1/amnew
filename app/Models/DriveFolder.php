<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** Cache of Drive folder ids by path. */
final class DriveFolder extends Model
{
    public static function find(string $path): ?string
    {
        $row = self::fetchOne('SELECT folder_id FROM drive_folders WHERE path = :p', ['p' => $path]);
        return $row === null ? null : (string) $row['folder_id'];
    }

    public static function remember(string $path, string $folderId): void
    {
        self::db()->prepare('INSERT INTO drive_folders (path, folder_id) VALUES (:p, :f)
                             ON DUPLICATE KEY UPDATE folder_id = :f2')
            ->execute(['p' => $path, 'f' => $folderId, 'f2' => $folderId]);
    }

    /** Forget a path and each of its parent levels. */
    public static function forget(string $path): void
    {
        $stmt = self::db()->prepare('DELETE FROM drive_folders WHERE path = :p');
        while ($path !== '' && $path !== '.') {
            $stmt->execute(['p' => $path]);
            $path = str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/')) : '';
        }
    }
}
