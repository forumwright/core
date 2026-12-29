<?php

namespace Forumwright\Mail;

use Forumwright\Members\Pictures;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Forumwright\Support\SiteAddress;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * What stands at the top of every email: the community's logo, or its name with the first letter as a mark. Never Forumwright's,
 * and never APP_NAME: that's "Forumwright" in Docker, elsewhere the name from the day of the install.
 *
 * Mail programs don't show SVG, and some turn the page dark without asking: they recolor backgrounds and words, and leave
 * pictures alone. So the logo is a PNG on a ground of its own, in the email's own gray. Nobody sees it until the page around
 * it goes dark.
 */
final class Letterhead
{
    public const KEY = 'theme.logo_mail';

    /** The background of our emails: the ground is drawn in it, so changing it means saving every logo again. */
    public const LIGHT = '#eef1f6';

    private const DARK = '#111827';

    /** As shown, without the ground around it. The file has twice as many pixels, for sharp screens. */
    private const WIDE = 220;

    private const HIGH = 44;

    private const PIXELS = 16_000_000;

    public function __construct(private readonly Settings $settings, private readonly Theme $theme) {}

    public function name(): string
    {
        return SiteName::now();
    }

    /** For a line that's read as Markdown: "1. FC Köln" is a name there too, and not the first point of a list. */
    public function nameInText(): string
    {
        return NewMessageNotice::plain($this->name());
    }

    public function letter(): string
    {
        $name = trim($this->name());

        return mb_strtoupper((string) (function_exists('grapheme_substr') ? grapheme_substr($name, 0, 1) : mb_substr($name, 0, 1)));
    }

    public function accent(): string
    {
        return $this->theme->palette()['light']['accent'];
    }

    public function onAccent(): string
    {
        return $this->theme->palette()['light']['on-accent'];
    }

    /**
     * The band on top of an email: its color, the light in its corner, and the rings around numbers. White words read on the
     * first two whatever color the community has.
     *
     * @param  'people'|'account'|'money'|'check'  $tone
     * @return array{string, string, string}
     */
    public function band(string $tone): array
    {
        [$color, $light] = ['account' => ['#1f2a44', '#4f7cff'], 'money' => ['#0b4f3a', '#34d399'], 'check' => ['#7a2415', '#ff9d6b']][$tone] ?? [Theme::mix($this->accent(), '#0d0b12', .55), Theme::mix($this->accent(), '#ffffff', .5)];
        for ($i = 0; $i < 20 && Theme::contrast('#ffffff', $color) < 8; $i++) {
            $color = Theme::mix($color, '#000000', .9);
        }
        $glow = Theme::mix($color, $light, .62);
        for ($i = 0; $i < 20 && Theme::contrast('#ffffff', $glow) < 4.6; $i++) {
            $glow = Theme::mix($glow, $color, .85);
        }

        return [$color, $glow, Theme::mix($light, '#ffffff', .7)];
    }

    /** The community's own icon, or null: then it's the first letter. */
    public function mark(): ?string
    {
        return $this->theme->values()['icon'] === null ? null : SiteAddress::during(fn (): string => url($this->theme->icon(180)));
    }

    /** Behind somebody's words. */
    public function soft(): string
    {
        return Theme::mix($this->accent(), '#ffffff', .07);
    }

    public function softDark(): string
    {
        return Theme::mix($this->accent(), '#171e29', .14);
    }

    /** @return array{src: string, width: int, height: int}|null null: the name stands there */
    public function logo(): ?array
    {
        $logo = $this->settings->get(self::KEY);
        if (! is_array($logo) || ! is_string($logo['path'] ?? null) || ($logo['of'] ?? null) !== $this->theme->values()['logo']) {
            return null;
        }

        return ['src' => SiteAddress::during(fn (): string => url(Storage::disk('public')->url($logo['path']))), 'width' => (int) $logo['width'], 'height' => (int) $logo['height']];
    }

    /** The community's logo, when emails can't show it yet. */
    public function waits(): ?string
    {
        return $this->theme->hasOwnLogo() && $this->logo() === null && ! $this->refused() ? $this->theme->values()['logo'] : null;
    }

    /** This logo can't become a picture here: too large for the server's memory, or its file is broken. Not tried again until it changes. */
    public function refused(): bool
    {
        $kept = $this->settings->get(self::KEY);

        return is_array($kept) && isset($kept['refused']) && ($kept['of'] ?? null) === $this->theme->values()['logo'];
    }

    public static function canDraw(): bool
    {
        return function_exists('imagecreatefromstring');
    }

    /**
     * Makes the emails' picture of a logo. It's one address for everyone, so it says nothing about who opens an email. Older
     * ones stay: the emails that went out with them still show them.
     *
     * @param  string  $of  the saved logo, on the public disk
     * @param  string|null  $picture  a picture of it, for an SVG: GD can't read those, the owner's browser can
     */
    public function keep(string $of, ?string $picture = null): bool
    {
        $raw = $picture ?? (string) Storage::disk('public')->get($of);
        $is = self::canDraw() ? @getimagesizefromstring($raw) : false;
        if ($is === false || ! in_array($is[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            return false;
        }
        // PHP doesn't refuse a picture there's no memory for, it dies, and that would be the owner's dashboard, at every visit. So it's
        // written down as refused before it's opened, and taken back when it worked. Its size is read before that: a small file can be a huge picture.
        if ($picture === null) {
            $this->settings->set(self::KEY, ['of' => $of, 'refused' => true]);
        }
        if ($is[0] < 1 || $is[1] < 1 || $is[0] * $is[1] > self::PIXELS || ! Pictures::fits($is[0] * $is[1], $is[2], strlen($raw))) {
            return false;
        }
        $logo = @imagecreatefromstring($raw);
        if ($logo === false || ! imagepalettetotruecolor($logo)) {
            return false;
        }
        $drawn = self::draw($logo);
        $path = 'branding/mail/'.substr(hash('sha256', $drawn['png']), 0, 24).'.png';
        if (! Storage::disk('public')->put($path, $drawn['png'])) {
            $this->settings->forget(self::KEY); // a full disk isn't the logo's fault

            return false;
        }
        $this->settings->set(self::KEY, ['of' => $of, 'path' => $path, 'width' => $drawn['width'], 'height' => $drawn['height']]);

        return true;
    }

    /** @return array{png: string, width: int, height: int} the logo on its ground, and how large it's shown */
    public static function draw(GdImage $logo): array
    {
        [$w, $h] = [imagesx($logo), imagesy($logo)];
        $by = min(self::WIDE / $w, self::HIGH / $h, 1);
        [$wide, $high] = [max(1, (int) round($w * $by)), max(1, (int) round($h * $by))];
        [$side, $top] = [12, 9];
        $all = imagecreatetruecolor(($wide + 2 * $side) * 2, ($high + 2 * $top) * 2);
        imagealphablending($all, false);
        imagefill($all, 0, 0, (int) imagecolorallocatealpha($all, 238, 241, 246, 127));
        imagealphablending($all, true);
        imageantialias($all, true);
        [$r, $g, $b] = sscanf(self::ground($logo), '#%2x%2x%2x');
        $ground = (int) imagecolorallocate($all, $r, $g, $b);
        [$x, $y, $d] = [imagesx($all) - 1, imagesy($all) - 1, 40];
        imagefilledrectangle($all, $d / 2, 0, $x - $d / 2, $y, $ground);
        imagefilledrectangle($all, 0, $d / 2, $x, $y - $d / 2, $ground);
        foreach ([[$d / 2, $d / 2], [$x - $d / 2, $d / 2], [$d / 2, $y - $d / 2], [$x - $d / 2, $y - $d / 2]] as [$cx, $cy]) {
            imagefilledellipse($all, (int) $cx, (int) $cy, $d, $d, $ground);
        }
        imagecopyresampled($all, $logo, $side * 2, $top * 2, 0, 0, $wide * 2, $high * 2, $w, $h);
        imagesavealpha($all, true);
        ob_start();
        imagepng($all, null, 9);

        return ['png' => (string) ob_get_clean(), 'width' => $wide + 2 * $side, 'height' => $high + 2 * $top];
    }

    /** Light, unless the logo itself is so light that nobody would see it there: one made for a dark header. */
    private static function ground(GdImage $logo): string
    {
        $seen = $clear = 0;
        [$w, $h] = [imagesx($logo), imagesy($logo)];
        for ($x = 0; $x < 60; $x++) {
            for ($y = 0; $y < 20; $y++) {
                $c = imagecolorsforindex($logo, (int) imagecolorat($logo, (int) ($x * $w / 60), (int) ($y * $h / 20)));
                if ($c['alpha'] < 64) {
                    $seen++;
                    $clear += Theme::contrast(sprintf('#%02x%02x%02x', $c['red'], $c['green'], $c['blue']), self::LIGHT) >= 2 ? 1 : 0;
                }
            }
        }

        return $seen > 0 && $clear / $seen < .1 ? self::DARK : self::LIGHT;
    }
}
