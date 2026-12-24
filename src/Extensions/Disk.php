<?php

namespace Forumwright\Extensions;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/** Files the manager can't afford to find half-written: each one is written beside itself, checked, then moved into place. */
final class Disk
{
    /** @param array<array-key, mixed> $data */
    public static function put(string $file, array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        self::folder(dirname($file));
        $tmp = $file.'.'.bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json) !== strlen($json) || ! @rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Forumwright couldn’t write to '.dirname($file).'. Is the disk full?');
        }
    }

    /** Laravel's report() throws the error again when the log can't be written, and on a full disk it can't. */
    public static function log(Throwable $e): void
    {
        try {
            report($e);
        } catch (Throwable) {
        }
    }

    /** @return int|null bytes, or null when this host doesn't say */
    public static function free(): ?int
    {
        $free = function_exists('disk_free_space') ? @disk_free_space(storage_path()) : false;

        return $free === false ? null : (int) $free;
    }

    /** @return array<array-key, mixed> empty when it's missing or damaged */
    public static function read(string $file): array
    {
        $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;

        return is_array($data) ? $data : [];
    }

    public static function folder(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Forumwright couldn’t make the folder '.$dir.'. Is the disk full, or is it not writable?');
        }
    }

    /** Remove a folder, but only one that is inside $root. */
    public static function remove(string $dir, string $root): void
    {
        $real = realpath($dir);
        $inside = realpath($root);
        if ($real === false || $inside === false || is_link($dir) || ! str_starts_with($real, $inside.DIRECTORY_SEPARATOR)) {
            return;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $f) {
            $f->isDir() && ! $f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($real);
    }
}
