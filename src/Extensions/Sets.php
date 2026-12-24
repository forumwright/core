<?php

namespace Forumwright\Extensions;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Installed extensions live in sets: storage/extensions/sets/<id>/ holds every one of them with everything they need. A set
 * is built complete in a new folder and never written to again once it's live, so PHP's code cache can't mix two versions.
 * current.json says which set is live. It's replaced whole and read as data, never as code.
 *
 * In storage/, because that's the one folder both the updater and a Docker update keep.
 */
final class Sets
{
    public static function root(): string
    {
        return storage_path('extensions');
    }

    public static function path(string $id): string
    {
        return self::root().'/sets/'.$id;
    }

    /** The live set, or null. A pointer that is damaged, or whose folder is gone, counts as no set: the site goes on without. */
    public static function current(): ?string
    {
        return self::usable(self::pointer()['set'] ?? null);
    }

    /** The one before it, for Undo. */
    public static function previous(): ?string
    {
        return self::usable(self::pointer()['was'] ?? null);
    }

    /** @return array<array-key, mixed> */
    private static function pointer(): array
    {
        return Disk::read(self::root().'/current.json');
    }

    private static function usable(mixed $id): ?string
    {
        return is_string($id) && preg_match('/^[a-f0-9]{16}$/', $id) && is_file(self::path($id).'/extensions.json') && is_file(self::path($id).'/vendor/autoload.php') ? $id : null;
    }

    public static function pointTo(?string $id, ?string $was): void
    {
        Disk::put(self::root().'/current.json', ['set' => $id, 'was' => $was]);
    }

    /** A copy of the pointer as it is, so going back is a rename: that works on a full disk too. */
    public static function rememberPointer(): void
    {
        if (! is_file(self::root().'/current.json')) {
            self::pointTo(null, null);
        }
        Disk::put(self::root().'/before.json', self::pointer());
    }

    public static function pointBack(): void
    {
        if (is_file(self::root().'/before.json')) {
            rename(self::root().'/before.json', self::root().'/current.json');
        }
    }

    /**
     * What's in a set, as the registry needs it.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function extensions(string $id): array
    {
        $out = [];
        foreach (Disk::read(self::path($id).'/extensions.json') as $e) {
            if (is_array($e) && is_string($e['id'] ?? null)) {
                $dir = self::path($id).'/vendor/'.$e['package'];
                $out[$e['id']] = ['path' => $dir, 'extendFile' => $dir.'/extend.php', 'source' => 'installed', 'autoload' => []] + $e;
            }
        }

        return $out;
    }

    /** "sample/badges" is "sample-badges" everywhere: nobody can take over another extension's settings by naming itself after it. */
    public static function idFor(string $package): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($package)), '-');
    }

    /** @param list<string|null> $keep */
    public static function tidy(array $keep): void
    {
        foreach (glob(self::root().'/sets/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (! in_array(basename($dir), $keep, true)) {
                Disk::remove($dir, self::root());
            }
        }
    }

    /** The folder, closed to the web on hosts that would serve it. */
    public static function prepare(): void
    {
        Disk::folder(self::root().'/sets');
        if (! is_file(self::root().'/.htaccess')) {
            @file_put_contents(self::root().'/.htaccess', "Require all denied\n");
        }
    }

    /** Whether the web server hands out what's in the folder: asked from outside, as a visitor would. */
    public static function exposed(): bool
    {
        self::prepare();
        $name = 'probe-'.bin2hex(random_bytes(6)).'.txt';
        $proof = bin2hex(random_bytes(12));
        if (@file_put_contents(self::root().'/'.$name, $proof) === false) {
            return false; // not writable: the install says so by itself
        }
        try {
            foreach (array_unique([url('/storage/extensions/'.$name), dirname(url('/')).'/storage/extensions/'.$name]) as $address) {
                if (filter_var($address, FILTER_VALIDATE_URL) && str_contains(Http::timeout(5)->get($address)->body(), $proof)) {
                    return true;
                }
            }
        } catch (Throwable) {
            // This server can't ask itself: nothing learned either way.
        } finally {
            @unlink(self::root().'/'.$name);
        }

        return false;
    }
}
