<?php

namespace Forumwright\Support;

use Composer\InstalledVersions;
use Forumwright\Forumwright;
use Forumwright\Update\Updates;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * A site installed with Composer: `composer update` changes the code only. These bring the rest along, the public files
 * and the database, and notice it when Composer's scripts didn't run.
 */
final class Release
{
    private static ?string $pretend = null;

    /** For tests: as if Composer had installed this version. */
    public static function pretend(?string $version): void
    {
        self::$pretend = $version;
    }

    /** The version Composer installed, or null: the zip and a development copy carry core as a folder, without one. */
    public static function composer(): ?string
    {
        if (self::$pretend !== null) {
            return self::$pretend;
        }
        static $known = false;
        if ($known === false) {
            $v = InstalledVersions::isInstalled('forumwright/core') ? (string) InstalledVersions::getPrettyVersion('forumwright/core') : '';
            $known = self::of($v, fn (): ?string => self::from());
        }

        return $known;
    }

    /**
     * A real version isn't enough: a zip can be built with one, and it's still a folder.
     *
     * @param  callable(): ?string  $from  what Composer wrote down: path, zip or git
     */
    public static function of(string $version, callable $from): ?string
    {
        return $version === '' || str_contains($version, 'dev') || in_array($from(), [null, 'path'], true) ? null : ltrim($version, 'v');
    }

    /** Updates::coreFrom() reads half a megabyte: only when that file is another one than the last time. */
    private static function from(): ?string
    {
        $file = base_path('vendor/composer/installed.json');
        $is = @filemtime($file).'-'.@filesize($file).' ';
        $note = storage_path('framework/forumwright-from');
        $last = (string) @file_get_contents($note);
        if (str_starts_with($last, $is)) {
            return substr($last, strlen($is));
        }
        $from = Updates::coreFrom();
        if ($from !== null) {
            @file_put_contents($note, $is.$from, LOCK_EX);
        }

        return $from;
    }

    /** What the public files are made of: ours, and those the admin's own library puts there. */
    private static function files(): string
    {
        return self::composer().' '.InstalledVersions::getPrettyVersion('filament/filament').' '.InstalledVersions::getPrettyVersion('livewire/livewire');
    }

    /**
     * Scripts, styles and pictures of this version, into the public folder. One at a time, and each file is moved into place when
     * it's whole: nobody is ever sent half of one. The lists of files go last, so a page never asks for one that isn't there.
     */
    public static function publish(bool $now = false, ?string $from = null): bool
    {
        $mark = public_path('build/forumwright.txt');
        if (@file_get_contents($mark) === self::files()) {
            return true;
        }
        $failed = storage_path('framework/forumwright-publish-failed');
        if (! $now && time() - (int) @filemtime($failed) < 60) {
            return false; // tried a moment ago: not on every request
        }
        $lock = @fopen(storage_path('framework/forumwright-publish.lock'), 'c');
        if ($lock !== false && ! flock($lock, LOCK_EX | ($now ? 0 : LOCK_NB))) {
            return false; // somebody's request is at it
        }
        try {
            clearstatcache();
            if (@file_get_contents($mark) === self::files()) {
                return true;
            }
            $from ??= Forumwright::path('public');
            $last = [];
            $ours = [];
            foreach (File::allFiles($from) as $file) {
                $ours[$file->getRelativePathname()] = true;
                if (str_ends_with($file->getFilename(), 'manifest.json')) {
                    $last[] = $file->getRelativePathname();
                } else {
                    self::put($from, $file->getRelativePathname());
                }
            }
            if (Artisan::call('filament:assets') !== 0) {
                throw new RuntimeException('The admin’s scripts and styles couldn’t be put in the public folder.');
            }
            foreach ($last as $path) {
                self::put($from, $path);
            }
            // Pages that were open before still ask for the old ones: two days.
            foreach (glob(public_path('build/assets/*')) ?: [] as $old) {
                if (! isset($ours['build/assets/'.basename($old)]) && filemtime($old) < time() - 2 * 86400) {
                    @unlink($old);
                }
            }
            if (@file_put_contents($mark, self::files()) === false) {
                throw new RuntimeException('Nothing can be written in '.dirname($mark).'.');
            }
            @unlink($failed);

            return true;
        } catch (Throwable $e) {
            @file_put_contents($failed, mb_substr($e->getMessage(), 0, 500));
            Log::error('The public files of this version couldn’t be put in place: '.$e->getMessage());

            return false;
        } finally {
            if ($lock !== false) {
                fclose($lock);
            }
        }
    }

    private static function put(string $from, string $path): void
    {
        $to = public_path($path);
        File::ensureDirectoryExists(dirname($to));
        $new = $to.'.'.bin2hex(random_bytes(4)).'.new';
        if (! @copy($from.'/'.$path, $new) || ! @rename($new, $to)) {
            @unlink($new);
            throw new RuntimeException('Nothing can be written in '.dirname($to).'.');
        }
    }

    /** Why the public files are still those of the version before, for the admin; null when all is well. */
    public static function trouble(): ?string
    {
        $failed = storage_path('framework/forumwright-publish-failed');

        return self::composer() !== null && is_file($failed) ? trim((string) @file_get_contents($failed)) : null;
    }

    public static function mark(): string
    {
        return storage_path('framework/forumwright-version');
    }

    /** The database is this version's. */
    public static function settled(): bool
    {
        return self::composer() === null || trim((string) @file_get_contents(self::mark())) === self::composer();
    }

    /** Nobody else is bringing the database along: Composer isn't at work, with half of its files changed. */
    public static function unattended(): bool
    {
        return ! self::settled() && ! is_file(storage_path('framework/forumwright-updating'));
    }

    public static function settle(): void
    {
        if (self::composer() !== null) {
            SafeFile::put(self::mark(), (string) self::composer());
        }
    }
}
