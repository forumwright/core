<?php

namespace Forumwright\Courses;

use Forumwright\Door\NewAddresses;
use Forumwright\Members\Pictures;
use Forumwright\Pages\Renderer;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Once, for covers from before they were drawn again: a phone's photo has in its file where it was taken, and anybody could
 * read it there. A few at a time from the cron. The picture itself stays as it is, under a new address: no cache keeps the old.
 */
final class OldCovers
{
    /** The last course looked at, or "all". */
    public const KEY = 'courses.covers_looked_at';

    public static function left(): bool
    {
        return app(Settings::class)->get(self::KEY) !== 'all';
    }

    public static function run(float $until): void
    {
        $settings = app(Settings::class);
        $disk = Storage::disk('public');
        while (self::left() && microtime(true) < $until) {
            $course = DB::table('courses')->where('id', '>', (int) $settings->get(self::KEY, 0))->whereNotNull('cover_path')->orderBy('id')->first(['id', 'cover_path']);
            if ($course === null) {
                $settings->set(self::KEY, 'all');

                return;
            }
            $old = (string) $course->cover_path;
            $file = $disk->exists($old) ? (string) $disk->get($old) : '';
            $bare = Pictures::bare($file);
            if ($bare !== $file) {
                $new = 'course-covers/'.Str::random(40).'.jpg';
                if (! $disk->put($new, $bare)) {
                    $disk->delete($new);

                    return; // the disk is full: the old one stays, and is tried again
                }
                NewAddresses::write($old, $new, ['']); // a backup without files finds it by that
                $moved = DB::table('courses')->where('cover_path', $old)->update(['cover_path' => $new]);
                $disk->delete($moved === 0 ? $new : $old); // none: it was changed just now
                app(Renderer::class)->forget(); // built pages have the address in them
            }
            $settings->set(self::KEY, (int) $course->id);
        }
    }
}
