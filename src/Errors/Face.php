<?php

namespace Forumwright\Errors;

use Forumwright\Extensions\Disk;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Throwable;

/**
 * What a page shows of the community when nothing can be asked anymore: its name, its color and the address of its logo,
 * in one small file. Never anything else: everybody sees it. It's written when one of them is saved, and checked whenever
 * an error page is made that can still ask.
 */
final class Face
{
    /** Saving one of these writes the file. */
    public const KEYS = ['site.name', 'theme.accent', 'theme.icon'];

    /** Tests have their own. */
    public static ?string $file = null;

    public static function file(): string
    {
        return self::$file ?? storage_path('framework/forumwright-face.json');
    }

    /** @return array{name: string, color: string|null, logo: string|null} */
    public static function read(): array
    {
        try {
            $is = Disk::read(self::file());
        } catch (Throwable) {
            $is = [];
        }
        $text = fn (string $key): ?string => is_string($is[$key] ?? null) && $is[$key] !== '' ? $is[$key] : null;
        $color = $text('color');

        return [
            'name' => $text('name') ?? self::given(),
            'color' => $color !== null && preg_match('/^#[0-9a-f]{6}$/D', $color) ? $color : null,
            'logo' => $text('logo'),
        ];
    }

    /** Writes it when something changed. It never stops what called it. */
    public static function keep(Settings $settings): void
    {
        try {
            if (! $settings->wereRead()) {
                return; // the database is away: the defaults it answers with aren't this community
            }
            $theme = new Theme($settings); // a fresh one: an owner's unsaved draft is only theirs
            $is = [
                'name' => trim((string) $settings->get('site.name', '')) ?: self::given(),
                'color' => Theme::paletteOf(Theme::clean(['accent' => $settings->get('theme.accent')])['accent'])['light']['accent'],
                'logo' => $settings->get('theme.icon') === null ? null : self::address($theme->icon(180)),
            ];
            if (Disk::read(self::file()) !== $is) {
                Disk::put(self::file(), $is);
            }
        } catch (Throwable) {
            // A full disk, a folder that can't be written to: the pages get along without it.
        }
    }

    /** Without the site's own host, so it goes on working when the community moves to another address. */
    private static function address(string $url): string
    {
        return parse_url($url, PHP_URL_HOST) === parse_url((string) config('app.url'), PHP_URL_HOST) ? (parse_url($url, PHP_URL_PATH) ?: $url) : $url;
    }

    private static function given(): string
    {
        try {
            return (string) config('app.name', '');
        } catch (Throwable) {
            return '';
        }
    }
}
