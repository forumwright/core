<?php

namespace Forumwright\Mail;

use Closure;
use Forumwright\Settings\Settings;

/**
 * The name on every email. Laravel's own email pages (the top, the bottom, "Regards, …") print config('app.name'): the one
 * from the day the site was installed. While an email is made it's the one the site has now. In the config for just that
 * long, so nothing that runs for hours, or caches the config, keeps an old one.
 */
final class SiteName
{
    /** What the .env says, while the config says something else. */
    private static ?string $given = null;

    public static function now(): string
    {
        return trim((string) app(Settings::class)->get('site.name')) ?: self::given();
    }

    public static function given(): string
    {
        return self::$given ?? (string) config('app.name');
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $make
     * @return T
     */
    public static function during(Closure $make): mixed
    {
        $before = [self::$given, config('app.name')];
        self::$given = self::given();
        config(['app.name' => self::now()]);
        try {
            return $make();
        } finally {
            self::$given = $before[0];
            config(['app.name' => $before[1]]);
        }
    }
}
