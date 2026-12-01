<?php

declare(strict_types=1);

namespace Lsr\Translations;

use RuntimeException;

/** @internal Writes a file through a temporary sibling and `rename()`, so readers never see partial contents. */
final class AtomicFile
{
    public static function write(string $path, string $contents): void {
        $directory = dirname($path);
        if ( ! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create translation directory: ' . $directory);
        }
        $temporary = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
        try {
            if (file_put_contents($temporary, $contents, LOCK_EX) !== strlen($contents)) {
                throw new RuntimeException('Unable to write translation file: ' . $path);
            }
            if (is_file($path)) {
                $permissions = fileperms($path);
                if ($permissions !== false) {
                    chmod($temporary, $permissions & 0777);
                }
            }
            if ( ! rename($temporary, $path)) {
                throw new RuntimeException('Unable to replace translation file: ' . $path);
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
