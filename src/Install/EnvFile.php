<?php

namespace Forumwright\Install;

use Closure;

/**
 * The settings file (.env). Every page reads it, also while it's being written: so it's never half there. The new text goes
 * into a file beside it that then takes its place. Several first visits at once take turns.
 */
final class EnvFile
{
    /** Where it really is: the Docker image keeps it in the storage volume, with a link in the main folder. */
    public static function path(): string
    {
        $path = base_path('.env');

        return realpath($path) ?: $path;
    }

    /**
     * One visit at a time. On a disk without locks they don't wait for each other, and the file is still whole then.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function locked(Closure $work): mixed
    {
        $lock = @fopen(storage_path('framework/setup.lock'), 'c');
        if ($lock !== false) {
            @flock($lock, LOCK_EX);
        }
        try {
            return $work();
        } finally {
            if ($lock !== false) {
                fclose($lock);
            }
        }
    }

    /** '' when there's none yet, null when it's there but can't be read. */
    public static function read(): ?string
    {
        clearstatcache();
        $text = @file_get_contents(self::path());

        return $text === false ? (file_exists(self::path()) ? null : '') : $text;
    }

    /** The app key that's in it, or ''. */
    public static function key(string $text): string
    {
        return preg_match('/^APP_KEY=[ \t]*["\']?([^"\'\s#]+)/m', $text, $m) ? $m[1] : '';
    }

    /**
     * The text with these keys set, everything else (and its comments) as it was.
     *
     * @param  array<string, string>  $values
     */
    public static function with(string $text, array $values): string
    {
        foreach ($values as $key => $value) {
            $value = (string) $value;
            $quoted = preg_match('/[\s#"\'\\\\$]/', $value) ? '"'.addcslashes($value, '"\$').'"' : $value;
            $line = $key.'='.$quoted;
            $text = preg_match('/^'.preg_quote($key, '/').'=.*$/m', $text)
                ? (string) preg_replace('/^'.preg_quote($key, '/').'=.*$/m', str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $text)
                : ltrim(rtrim($text)."\n".$line."\n");
        }

        return $text;
    }

    /** False: it's as it was before. */
    public static function write(string $text): bool
    {
        clearstatcache();
        $path = self::path();
        $there = is_file($path);
        if ($there && ! is_writable($path)) {
            return false;
        }
        $new = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
        $old = umask(0077); // it holds passwords: nobody else reads it, not even for a moment
        $made = is_writable(dirname($path)) && @file_put_contents($new, $text) === strlen($text);
        umask($old);
        // The same person's file with the same permissions, or not at all: someone else's keeps its owner by being written in place.
        $same = $made && @chmod($new, $there ? fileperms($path) & 0777 : 0666 & ~$old)
            && (! $there || (fileowner($new) === fileowner($path) && (filegroup($new) === filegroup($path) || @chgrp($new, (int) filegroup($path)))));
        if ($same && @rename($new, $path)) {
            return true;
        }
        @unlink($new);

        return $there && self::over($path, $text);
    }

    /** The folder can't be written to, but the file can: over the old text in one go, never emptied or shorter on the way. */
    private static function over(string $path, string $text): bool
    {
        $file = @fopen($path, 'c');
        if ($file === false) {
            return false;
        }
        // Somebody who's reading the old text can still get what's longer now: that starts on a new line, or they'd have half of one.
        $was = (int) filesize($path);
        if (strlen($text) > $was) {
            $cut = (int) strrpos("\n".substr($text, 0, $was), "\n");
            $text = substr($text, 0, $cut).str_repeat("\n", $was - $cut).substr($text, $cut);
        }
        $text = str_pad($text, $was, "\n");
        $done = fwrite($file, $text) === strlen($text);
        fclose($file);

        return $done;
    }
}
