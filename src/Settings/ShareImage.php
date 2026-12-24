<?php

namespace Forumwright\Settings;

use Illuminate\Support\Facades\Storage;

/**
 * The picture a shared link shows (og:image) on Discord, Slack, Facebook, X, iMessage and the rest. The admin can
 * upload one in Appearance; until then the site draws its own, 1200 by 630, from its colour and icon, so a link
 * to a new community never goes out without a picture. Drawn once per colour and icon, then kept.
 */
class ShareImage
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    /** Bump when the drawing changes, so every site draws it again. */
    private const VERSION = 1;

    private const NAVY = '#0f141c';

    public function __construct(private readonly Settings $settings, private readonly Theme $theme) {}

    /** The full address of the picture to share. */
    public function url(): string
    {
        $own = $this->uploaded();

        return $own !== null ? Storage::disk('public')->url($own) : route('forumwright.share-image', ['v' => $this->version()]);
    }

    /** The admin's own picture (a path on the public disk), or null. */
    public function uploaded(): ?string
    {
        $path = $this->settings->get('site.share_image');

        return is_string($path) && $path !== '' ? $path : null;
    }

    /** Changes with the colour and the icon, so link previews pick up a new picture. */
    public function version(): string
    {
        $icon = $this->theme->iconFile();

        return substr(md5(self::VERSION.$this->theme->values()['accent'].$icon.@filemtime($icon)), 0, 10);
    }

    /** The drawn picture as PNG bytes. */
    public function generated(): string
    {
        $path = 'share/'.$this->version().'.png';
        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            return (string) $disk->get($path);
        }
        $png = $this->draw();
        foreach ($disk->files('share') as $old) {
            $disk->delete($old); // only the current colour and icon are ever asked for
        }
        $disk->put($path, $png);

        return $png;
    }

    private function draw(): string
    {
        [$w, $h] = [self::WIDTH, self::HEIGHT];
        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, true);
        $accent = $this->theme->values()['accent'];
        // Top to bottom: the site's colour, deepened, into near-black, so any colour (even a pale one) reads as rich.
        $top = self::rgb(Theme::mix($accent, self::NAVY, .78));
        $bottom = self::rgb(Theme::mix($accent, self::NAVY, .22));
        for ($y = 0; $y < $h; $y++) {
            $t = $y / ($h - 1);
            $c = (int) imagecolorallocate($canvas, ...array_map(fn ($a, $b) => (int) round($a + ($b - $a) * $t), $top, $bottom));
            imageline($canvas, 0, $y, $w - 1, $y, $c);
        }
        // A soft glow behind the icon, and two faint rings, as on the site's own hero.
        $cx = intdiv($w, 2);
        $cy = intdiv($h, 2);
        $glow = self::rgb(Theme::mix($accent, '#ffffff', .55));
        for ($r = 420; $r > 0; $r -= 6) {
            $alpha = 127 - (int) round(10 * (1 - $r / 420) ** 2);
            imagefilledellipse($canvas, $cx, $cy, $r * 2, $r * 2, (int) imagecolorallocatealpha($canvas, ...[...$glow, $alpha]));
        }
        imagesetthickness($canvas, 2);
        foreach ([[300, 112], [400, 118]] as [$r, $alpha]) {
            imageellipse($canvas, $cx, $cy, $r * 2, $r * 2, (int) imagecolorallocatealpha($canvas, 255, 255, 255, $alpha));
        }
        $icon = @imagecreatefrompng($this->theme->iconFile()) ?: @imagecreatefrompng(public_path('brand/icon-512.png'));
        if ($icon !== false) {
            $size = 260;
            // A shadow under the icon, then the icon itself.
            for ($i = 24; $i > 0; $i -= 3) {
                imagefilledellipse($canvas, $cx, $cy + 18, $size + $i * 2, $size + $i * 2, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 124));
            }
            imagecopyresampled($canvas, $icon, $cx - intdiv($size, 2), $cy - intdiv($size, 2), 0, 0, $size, $size, imagesx($icon), imagesy($icon));
        }
        ob_start();
        imagepng($canvas, null, 9);

        return (string) ob_get_clean();
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }
}
