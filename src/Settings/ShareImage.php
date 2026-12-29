<?php

namespace Forumwright\Settings;

use Forumwright\Door\Door;
use Forumwright\Support\SiteAddress;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The picture a shared link shows (og:image) on Discord, Slack, Facebook, X, iMessage and the rest, 1200 by 630. One of three:
 * - what the admin uploaded in Appearance;
 * - one with the community's name and tagline. The browser of whoever runs the site draws it (Admin\SharePicture), because PHP
 *   can't join Arabic letters or show Japanese without a font of 9 MB. Only while it still says what's true, and never on a
 *   closed community;
 * - until there's one of those, the icon on the site's colour, drawn here once and then kept.
 */
class ShareImage
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    /** Bump when the drawing changes, so every site draws it again. */
    private const VERSION = 1;

    /** The one with the name: what it says ("of") and its file. */
    private const DRAWN = 'site.share_drawn';

    /** Bump when resources/js/share-picture.js draws something else, so every site gets a new one. */
    private const DRAWN_VERSION = 1;

    private const NAVY = '#0f141c';

    public function __construct(private readonly Settings $settings, private readonly Theme $theme) {}

    /** The full address of the picture to share. */
    public function url(): string
    {
        $own = $this->uploaded() ?? $this->drawn();

        return $own !== null ? Storage::disk('public')->url($own) : route('forumwright.share-image', ['v' => $this->version()]);
    }

    /** The admin's own picture (a path on the public disk), or null. */
    public function uploaded(): ?string
    {
        $path = $this->settings->get('site.share_image');

        return is_string($path) && $path !== '' ? $path : null;
    }

    /** Its media type, for those who want to know before they fetch it. */
    public function type(): string
    {
        return match (pathinfo($this->uploaded() ?? $this->drawn() ?? '', PATHINFO_EXTENSION)) {
            'jpg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', default => 'image/png',
        };
    }

    /** The picture with the name (a path on the public disk), unless it says something that isn't true anymore. */
    public function drawn(): ?string
    {
        $drawn = $this->settings->get(self::DRAWN);

        return is_array($drawn) && is_string($drawn['path'] ?? null) && ($drawn['of'] ?? null) === $this->mark() && ! $this->closed() ? $drawn['path'] : null;
    }

    /**
     * What a browser should draw now, or null when there's nothing to do.
     *
     * @return array{mark: string, name: string, line: string, host: string, accent: string, icon: string}|null
     */
    public function wanted(): ?array
    {
        if ($this->uploaded() !== null || $this->closed() || (($path = $this->drawn()) !== null && Storage::disk('public')->exists($path))) {
            return null;
        }

        return ['mark' => $this->mark()] + $this->words();
    }

    /** Keeps what a browser drew. False: it's no longer wanted, isn't such a picture, or couldn't be saved. Then all stays as it was. */
    public function keep(string $mark, string $bytes): bool
    {
        if (($this->wanted()['mark'] ?? null) !== $mark || strlen($bytes) > 1_000_000 || ! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return false;
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[2] !== IMAGETYPE_JPEG || [$info[0], $info[1]] !== [self::WIDTH, self::HEIGHT] || ($picture = @imagecreatefromstring($bytes)) === false) {
            return false;
        }
        // Written anew: nothing else that was in the file gets onto the site.
        ob_start();
        imagejpeg($picture, null, 88);
        $jpeg = (string) ob_get_clean();
        $path = 'branding/share/'.Str::lower(Str::random(24)).'.jpg';
        $disk = Storage::disk('public');
        $old = $this->settings->get(self::DRAWN);
        try {
            if ($jpeg === '' || ! $disk->put($path, $jpeg)) {
                $disk->delete($path); // a full disk: the half that did fit

                return false;
            }
            $this->settings->set(self::DRAWN, ['of' => $mark, 'path' => $path]);
        } catch (Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
        $this->delete($old);

        return true;
    }

    /** Takes the picture with the name away, and its address with it: when the community closes, or has a picture of its own. */
    public function forget(): void
    {
        if (($old = $this->settings->get(self::DRAWN)) !== null) {
            $this->settings->forget(self::DRAWN);
            $this->delete($old);
        }
    }

    /** The one with the name can't be shown now, whatever it says. */
    public function nameless(): bool
    {
        return $this->uploaded() !== null || $this->closed();
    }

    /** Closed to visitors: its name isn't on the picture. Anything unclear is closed, as at the door itself. */
    public function closed(): bool
    {
        return app(Door::class)->closed();
    }

    private function delete(mixed $drawn): void
    {
        if (is_array($drawn) && is_string($drawn['path'] ?? null) && str_starts_with($drawn['path'], 'branding/share/')) {
            Storage::disk('public')->delete($drawn['path']);
        }
    }

    /** @return array{name: string, line: string, host: string, accent: string, icon: string} */
    private function words(): array
    {
        $host = (string) parse_url(SiteAddress::root(), PHP_URL_HOST);
        $local = in_array($host, ['', 'localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost');

        return [
            'name' => trim((string) $this->settings->get('site.name', config('app.name'))),
            'line' => trim((string) $this->settings->get('site.tagline', '')),
            'host' => $local ? '' : ((function_exists('idn_to_utf8') ? idn_to_utf8($host) : false) ?: $host),
            'accent' => $this->theme->values()['accent'],
            // From this very address, or the browser wouldn't let the drawing be read.
            'icon' => (string) parse_url($this->theme->icon(512), PHP_URL_PATH),
        ];
    }

    private function mark(): string
    {
        return substr(hash('sha256', self::DRAWN_VERSION.json_encode($this->words(), JSON_THROW_ON_ERROR)), 0, 20);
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
