<?php

namespace Forumwright\App;

use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Illuminate\Support\Facades\Storage;

/**
 * The forum as an app on a home screen, modelled on Flarum 2.1's: a switch for it, the colour behind the icon,
 * and iPhone and iPad splash screens drawn from the app icon (one per screen size and orientation, made the first
 * time a device asks and kept). Unlike Flarum's, each screen also comes in dark, for phones in dark mode.
 */
final class HomeScreen
{
    /** [points wide, points tall, pixel ratio]: every iPhone and iPad screen, as Flarum 2.1 lists them. */
    public const SCREENS = [
        [320, 568, 2], [375, 667, 2], [414, 736, 3], [375, 812, 3], [414, 896, 2], [414, 896, 3], [390, 844, 3],
        [428, 926, 3], [393, 852, 3], [430, 932, 3], [402, 874, 3], [440, 956, 3], [420, 912, 3], [768, 1024, 2],
        [810, 1080, 2], [820, 1180, 2], [744, 1133, 2], [834, 1112, 2], [834, 1194, 2], [834, 1210, 2],
        [1024, 1366, 2], [1032, 1376, 2], [466, 678, 3],
    ];

    /** Opaque colours only: a see-through splash shows as black on phones. */
    public const COLOUR = '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i';

    public const LIGHT = '#f6f7f9';

    public const DARK = '#0f141c';

    /** The icon's size on a splash screen, in points. */
    private const ICON_POINTS = 128;

    private const VERSION = 1;

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('app.enabled', true);
    }

    public function background(): string
    {
        $colour = (string) $this->settings->get('app.background', self::LIGHT);

        return preg_match(self::COLOUR, $colour) ? strtolower($colour) : self::LIGHT;
    }

    /** @return list<array{href: string, media: string}> one per screen, orientation and colour scheme */
    public function links(): array
    {
        if (! $this->enabled()) {
            return [];
        }
        $links = [];
        foreach (self::SCREENS as [$w, $h, $ratio]) {
            foreach (['portrait' => [$w, $h], 'landscape' => [$h, $w]] as $orientation => [$across, $down]) {
                foreach (['light', 'dark'] as $scheme) {
                    $links[] = [
                        'href' => route('forumwright.splash', ['size' => ($across * $ratio).'x'.($down * $ratio).($scheme === 'dark' ? '-dark' : '')]).'?v='.$this->version(),
                        'media' => "(device-width: {$w}px) and (device-height: {$h}px) and (-webkit-device-pixel-ratio: {$ratio}) and (orientation: {$orientation}) and (prefers-color-scheme: {$scheme})",
                    ];
                }
            }
        }

        return $links;
    }

    /** A splash screen as PNG bytes, drawn once and kept; null for a size no device has. */
    public function splash(int $width, int $height, bool $dark): ?string
    {
        $ratio = $this->ratioFor($width, $height);
        if ($ratio === null || ! $this->enabled()) {
            return null;
        }
        $path = 'splash/'.$this->version().'/'.$width.'x'.$height.($dark ? '-dark' : '').'.png';
        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            return $disk->get($path);
        }
        $icon = @imagecreatefrompng(app(Theme::class)->iconFile());
        if ($icon === false) {
            return null;
        }
        $canvas = imagecreatetruecolor($width, $height);
        [$r, $g, $b] = self::rgb($dark ? self::DARK : $this->background());
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, $r, $g, $b));
        imagealphablending($canvas, true);
        $size = self::ICON_POINTS * $ratio;
        imagecopyresampled($canvas, $icon, intdiv($width - $size, 2), intdiv($height - $size, 2), 0, 0, $size, $size, imagesx($icon), imagesy($icon));
        ob_start();
        imagepng($canvas, null, 9);
        $png = (string) ob_get_clean();
        if (! $disk->put($path, $png)) {
            $disk->delete($path); // drawn again next time, instead of half a picture for good
        }

        return $png;
    }

    /** Changes when the colour or the icon does, so phones fetch new splash screens. */
    public function version(): string
    {
        $icon = app(Theme::class)->iconFile();

        return substr(md5(self::VERSION.$this->background().$icon.@filemtime($icon)), 0, 10);
    }

    private function ratioFor(int $width, int $height): ?int
    {
        foreach (self::SCREENS as [$w, $h, $ratio]) {
            if ([$width, $height] === [$w * $ratio, $h * $ratio] || [$width, $height] === [$h * $ratio, $w * $ratio]) {
                return $ratio;
            }
        }

        return null;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }
}
