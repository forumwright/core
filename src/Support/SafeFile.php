<?php

namespace Forumwright\Support;

use RuntimeException;

/** A small file written whole or not at all: on a full disk the old one stays as it was, never an empty one. */
final class SafeFile
{
    public static function put(string $file, string $text): void
    {
        $new = $file.'.new';
        if (@file_put_contents($new, $text) !== strlen($text) || ! @rename($new, $file)) {
            @unlink($new);
            throw new RuntimeException('Couldn’t write '.basename($file).': is the disk full?');
        }
        clearstatcache(true, $file);
    }
}
