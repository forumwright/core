<?php

namespace Forumwright\Settings;

use Forumwright\Models\User;
use Illuminate\Foundation\ViteException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Basic theming (free): one accent colour (its light and dark shades worked out and checked for readable
 * contrast), the default scheme, corners, header style, a font pairing, and the site's own logo and icon. All of it
 * is CSS custom properties and a few data attributes, so nothing is rebuilt. An admin's draft shows only in the
 * Appearance page's live preview until it's saved.
 */
final class Theme
{
    public const DEFAULT_ACCENT = '#2b59c3';

    /** @var string a setting: array<string, float>, a logo's file and how wide it stands in the header */
    private const LOGO_WIDTHS = 'theme.logo_widths';

    /** The built-in accent in dark mode, picked by hand. */
    private const DEFAULT_DARK_ACCENT = '#7aa2ff';

    public const SCHEMES = ['auto', 'light', 'dark'];

    public const CORNERS = ['sharp' => 6, 'soft' => 12, 'round' => 18];

    public const HEADERS = ['plain', 'brand', 'dark'];

    /**
     * Font pairings: [body, headings]. Bundled at build time and served from the site itself. 'system', the built-in look,
     * is each device's own font. 'instrument' was the default's name while its font never loaded, and saving Appearance for
     * any reason stored it, so it can't tell a choice from the default: like any unknown value it means 'system'.
     */
    public const FONTS = [
        'system' => ['system-ui', 'system-ui'],
        'instrument-sans' => ["'Instrument Sans'", "'Instrument Sans'"],
        'editorial' => ["'Instrument Sans'", "'Source Serif 4', Georgia"],
        'friendly' => ["'Nunito'", "'Nunito'"],
    ];

    private const LIGHT_SURFACE = '#ffffff';

    private const DARK_SURFACE = '#171e29';

    /** The built-in gray words (--fw-muted), in light and in dark mode. */
    public const GRAY = ['light' => '#5a6474', 'dark' => '#9aa4b5'];

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, mixed> */
    public function values(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }
        $v = [
            'accent' => (string) $this->settings->get('theme.accent', self::DEFAULT_ACCENT),
            'scheme' => (string) $this->settings->get('theme.scheme', 'auto'),
            'corners' => (string) $this->settings->get('theme.corners', 'soft'),
            'header' => (string) $this->settings->get('theme.header', 'plain'),
            'font' => (string) $this->settings->get('theme.font', 'system'),
            'logo' => $this->settings->get('theme.logo'),
            'logo_dark' => $this->settings->get('theme.logo_dark'),
            'icon' => $this->settings->get('theme.icon'),
        ];
        // An admin looking at the live preview sees their unsaved draft.
        $user = auth()->user();
        if (request()->query('fw_theme_preview') === '1' && $user instanceof User && $user->can('admin.access')) {
            $v = array_merge($v, (array) Cache::get(self::previewKey($user), []));
        }

        return $this->values = self::clean($v);
    }

    public static function previewKey(User $user): string
    {
        return 'fw-theme-preview:'.$user->id;
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array<string, mixed>
     */
    public static function clean(array $v): array
    {
        return [
            'accent' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($v['accent'] ?? '')) ? strtolower((string) $v['accent']) : self::DEFAULT_ACCENT,
            'scheme' => in_array($v['scheme'] ?? null, self::SCHEMES, true) ? $v['scheme'] : 'auto',
            'corners' => array_key_exists((string) ($v['corners'] ?? ''), self::CORNERS) ? $v['corners'] : 'soft',
            'header' => in_array($v['header'] ?? null, self::HEADERS, true) ? $v['header'] : 'plain',
            'font' => array_key_exists((string) ($v['font'] ?? ''), self::FONTS) ? $v['font'] : 'system',
            'logo' => is_string($v['logo'] ?? null) && $v['logo'] !== '' ? $v['logo'] : null,
            'logo_dark' => is_string($v['logo_dark'] ?? null) && $v['logo_dark'] !== '' ? $v['logo_dark'] : null,
            'icon' => is_string($v['icon'] ?? null) && $v['icon'] !== '' ? $v['icon'] : null,
        ];
    }

    /** @return array{light: array<string, string>, dark: array<string, string>, contrast: array<string, float>} */
    public function palette(): array
    {
        return self::paletteOf($this->values()['accent']);
    }

    /** @return array{light: array<string, string>, dark: array<string, string>, contrast: array<string, float>} */
    public static function paletteOf(string $accent): array
    {
        $light = self::tones($accent, self::LIGHT_SURFACE, self::GRAY['light'], 10);
        $dark = self::tones($accent, self::DARK_SURFACE, self::GRAY['dark'], 20);

        return [
            'light' => $light,
            'dark' => $dark,
            'contrast' => ['light' => round(self::contrast($light['accent'], self::LIGHT_SURFACE), 1), 'dark' => round(self::contrast($dark['accent'], self::DARK_SURFACE), 1)],
        ];
    }

    /**
     * A color for this surface, with its soft tone and the words that go on it. The soft tone is made of the color, and the
     * color has to read on both: a marked link stands on it, and a member's initials do. So do gray words, so a very bright
     * color gives less of itself to it.
     *
     * @param  int  $soft  how much of the color is in its soft tone, in percent, at most
     * @return array{accent: string, accent-soft: string, on-accent: string}
     */
    public static function tones(string $hex, string $surface, string $gray, int $soft): array
    {
        $at = self::luminance($surface);
        if ($at > .06 && $at < .4) {
            // A mid-tone leaves no room for a stronger color: it stays as it is, and the soft tone goes the other way.
            $accent = self::readableOn($hex, $surface);

            return ['accent' => $accent, 'accent-soft' => self::mix(self::luminance($accent) > $at ? '#000000' : '#ffffff', $surface, $soft / 100), 'on-accent' => self::textOn($accent)];
        }
        [$h, $s, $l] = self::hsl($hex);
        do {
            $accent = self::fromHsl($h, $s, $l);
            $part = $soft;
            while (self::contrast($gray, $tone = self::mix($accent, $surface, $part / 100)) < 4.5 && $part > 6) {
                $part -= 2;
            }
            $l = $at < .2 ? $l + .02 : $l - .02;
        } while (self::contrast($accent, $tone) < 4.5 && $l > 0 && $l < 1);

        return ['accent' => $accent, 'accent-soft' => $tone, 'on-accent' => self::textOn($accent)];
    }

    /**
     * The accent as the admin's shades: 600 is the site's accent in light mode (white words read on it), 400 the one in dark
     * mode (950 reads on it), and 500, for focus rings and switches, can be seen on white and on the dark background.
     *
     * @return array<int, string>
     */
    public function shades(): array
    {
        $p = $this->palette();
        $light = $p['light']['accent'];
        $dark = $this->values()['accent'] === self::DEFAULT_ACCENT ? self::DEFAULT_DARK_ACCENT : $p['dark']['accent'];
        foreach ([.5, .6, .4, .7, .3, .8, .2, .9, .1] as $part) {
            $between = self::mix($light, $dark, $part);
            if (min(self::contrast($between, self::LIGHT_SURFACE), self::contrast($between, self::DARK_SURFACE)) >= 3.2) {
                break;
            }
        }

        return [
            50 => self::mix($dark, '#ffffff', .1), 100 => self::mix($dark, '#ffffff', .2), 200 => self::mix($dark, '#ffffff', .4), 300 => self::mix($dark, '#ffffff', .7),
            400 => $dark, 500 => $between, 600 => $light,
            700 => self::mix($light, '#000000', .82), 800 => self::mix($light, '#000000', .67), 900 => self::mix($light, '#000000', .54), 950 => self::mix($light, '#000000', .2),
        ];
    }

    /** The <style> for every page: only what differs from the built-in theme. */
    public function css(): string
    {
        $v = $this->values();
        $p = $this->palette();
        [$body, $head] = self::FONTS[$v['font']];
        $vars = fn (array $set) => implode('', array_map(fn ($k, $c) => "--fw-{$k}:{$c};", array_keys($set), $set));
        $fallback = "ui-sans-serif,system-ui,sans-serif,'Apple Color Emoji','Segoe UI Emoji'";
        $root = '';
        $dark = '';
        if ($v['accent'] !== self::DEFAULT_ACCENT) { // the built-in palette was picked by hand: keep it as it is
            $root .= $vars($p['light']);
            $dark = $vars($p['dark']);
        }
        if ($v['corners'] !== 'soft') {
            $root .= '--fw-radius:'.self::CORNERS[$v['corners']].'px;';
        }
        if ($v['font'] !== 'system') {
            $root .= "--font-sans:{$body},{$fallback};--fw-font-head:{$head},{$fallback};";
        }
        // A coloured header keeps one colour in both schemes (the light shade); a dark one uses the dark shade.
        if ($v['header'] === 'brand') {
            $root .= $vars(self::header($p['light']['accent'], $p['light']['on-accent']));
        } elseif ($v['header'] === 'dark') {
            $darkAccent = $v['accent'] === self::DEFAULT_ACCENT ? self::DEFAULT_DARK_ACCENT : $p['dark']['accent'];
            $root .= '--fw-header-accent:'.$darkAccent.';--fw-header-on-accent:'.self::textOn($darkAccent).';';
        }
        $css = $root !== '' ? ':root{'.$root.'}' : '';
        if ($dark !== '') {
            $css .= ':root[data-theme="dark"]{'.$dark.'}';
            if ($v['scheme'] === 'auto') {
                $css .= "@media (prefers-color-scheme: dark){:root:not([data-theme='light']){".$dark.'}}';
            }
        }

        return $css;
    }

    /**
     * A header in the site's own color: what a marked link is tinted with (the words' own color, or black where they wouldn't
     * read on that) and the gray words, as gray as they can be.
     *
     * @return array<string, string>
     */
    private static function header(string $bg, string $fg): array
    {
        $tint = self::contrast($fg, self::mix($fg, $bg, .16)) >= 4.5 ? $fg : '#000000';
        for ($part = .78; $part < 1; $part += .02) {
            if (self::contrast($gray = self::mix($fg, $bg, $part), $bg) >= 4.5 && self::contrast($gray, self::mix($tint, $bg, .16)) >= 4.5) {
                break;
            }
        }

        return ['brand-bg' => $bg, 'brand-fg' => $fg, 'brand-tint' => $tint, 'brand-gray' => $part < 1 ? $gray : $fg];
    }

    /** The chosen pairing's @font-face rules. The built-in look adds none: it stays on each device's own font. */
    public function fonts(): HtmlString
    {
        return self::fontFaces(...self::FONTS[$this->values()['font']]);
    }

    /**
     * The @font-face rules for these font stacks, from the site's own build (vite.config.js). A browser downloads a
     * file only when text on the page uses it. A font the build doesn't have never stops a page: the text falls back to
     * the device's own, and the log says so once a day.
     */
    public static function fontFaces(string ...$stacks): HtmlString
    {
        // "'Source Serif 4', Georgia" is source-serif-4 in the build's font list; system-ui isn't in it.
        $names = array_filter(array_map(fn (string $stack) => preg_match("/^'([^']+)'/", $stack, $m) ? Str::slug($m[1]) : null, $stacks));

        try {
            return new HtmlString($names === [] ? '' : (string) Vite::fonts(array_values(array_unique($names))));
        } catch (ViteException $e) {
            if (Cache::add('fw-font-missing:'.md5($e->getMessage()), true, now()->addDay())) {
                report($e);
            }

            return new HtmlString;
        }
    }

    /** data-theme for <html>: forced light or dark, or null to follow the device. */
    public function forcedScheme(): ?string
    {
        $s = $this->values()['scheme'];

        return $s === 'auto' ? null : $s;
    }

    public function logo(bool $dark = false): string
    {
        $v = $this->values();
        $path = $dark ? ($v['logo_dark'] ?? $v['logo']) : $v['logo'];

        return $path !== null ? Storage::disk('public')->url($path) : asset($dark ? 'brand/logo-dark.svg' : 'brand/logo.svg');
    }

    public function hasOwnLogo(): bool
    {
        return $this->values()['logo'] !== null;
    }

    /**
     * How wide the logo stands in the header, in pixels, or null without one: the menu beside it is worked out before anything loads. Its file is
     * looked at once, when it's new; the setting goes by its name, and each upload has a new one.
     */
    public function logoWidth(): ?float
    {
        $v = $this->values();
        $paths = array_values(array_unique(array_filter([$v['logo'], $v['logo'] === null ? null : $v['logo_dark']])));
        if ($paths === []) {
            return null;
        }
        $known = array_intersect_key(array_filter((array) $this->settings->get(self::LOGO_WIDTHS, []), is_numeric(...)), array_flip($paths));
        if (count($known) < count($paths)) {
            try {
                foreach (array_diff($paths, array_keys($known)) as $path) {
                    $file = Storage::disk('public')->get($path);
                    if ($file === null) {
                        return LogoShape::MOST; // it isn't there now; nothing to remember
                    }
                    $known[$path] = LogoShape::width($file);
                }
                $this->settings->set(self::LOGO_WIDTHS, $known);
            } catch (\Throwable $e) {
                report($e);

                return LogoShape::MOST; // as wide as the header lets one be: the menu may be shorter than it has to be, never too long
            }
        }

        return (float) max($known);
    }

    /** The site's icon at a size (32, 180, 192, 512, or 'maskable'), or Forumwright's. */
    public function icon(string|int $size): string
    {
        $file = match ((string) $size) {
            '32' => 'favicon-32.png', '180' => 'apple-touch-icon.png', '192' => 'icon-192.png', 'maskable' => 'icon-512-maskable.png', default => 'icon-512.png',
        };
        $set = $this->values()['icon'];

        return $set !== null ? Storage::disk('public')->url($set.'/'.$file) : asset('brand/'.$file);
    }

    /** A local file path for the 512 icon (the splash screens draw from it). */
    public function iconFile(): string
    {
        $set = $this->values()['icon'];

        return $set !== null ? Storage::disk('public')->path($set.'/icon-512.png') : public_path('brand/icon-512.png');
    }

    /** The header's text tone when it has its own colour ('light' text on dark, 'dark' text on light), else null. */
    public function headerTone(): ?string
    {
        return match ($this->values()['header']) {
            'dark' => 'dark',
            'brand' => self::textOn($this->palette()['light']['accent']) === '#ffffff' ? 'dark' : 'light',
            default => null,
        };
    }

    /** The header's background, for the phone's status bar. */
    public function themeColor(bool $dark): string
    {
        return match ($this->values()['header']) {
            'brand' => $this->palette()[$dark ? 'dark' : 'light']['accent'],
            'dark' => '#111827',
            default => $dark ? self::DARK_SURFACE : self::LIGHT_SURFACE,
        };
    }

    /** The accent, darkened (on light) or lightened (on dark) just enough to read as text: 4.5 to 1 at least. */
    public static function readableOn(string $hex, string $surface): string
    {
        [$h, $s, $l] = self::hsl($hex);
        $darkSurface = self::luminance($surface) < .2;
        for ($i = 0; $i < 60 && self::contrast(self::fromHsl($h, $s, $l), $surface) < 4.5; $i++) {
            $l = $darkSurface ? min(1, $l + .02) : max(0, $l - .02);
        }

        return self::fromHsl($h, $s, $l);
    }

    public static function textOn(string $hex): string
    {
        return self::contrast('#ffffff', $hex) >= self::contrast('#0b1220', $hex) ? '#ffffff' : '#0b1220';
    }

    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }

    public static function luminance(string $hex): float
    {
        $c = array_map(function ($v) {
            $v /= 255;

            return $v <= .03928 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return .2126 * $c[0] + .7152 * $c[1] + .0722 * $c[2];
    }

    /** $a and $b mixed, $weightA of $a. */
    public static function mix(string $a, string $b, float $weightA): string
    {
        [$x, $y] = [self::rgb($a), self::rgb($b)];

        return sprintf('#%02x%02x%02x', ...array_map(fn ($i) => (int) round($x[$i] * $weightA + $y[$i] * (1 - $weightA)), [0, 1, 2]));
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function hsl(string $hex): array
    {
        [$r, $g, $b] = array_map(fn ($v) => $v / 255, self::rgb($hex));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, 0.0, $l];
        }
        $d = $max - $min;
        $s = $l > .5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h / 6, $s, $l];
    }

    private static function fromHsl(float $h, float $s, float $l): string
    {
        if ($s == 0) {
            $v = (int) round($l * 255);

            return sprintf('#%02x%02x%02x', $v, $v, $v);
        }
        $q = $l < .5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;
        $f = function ($t) use ($p, $q) {
            $t = $t < 0 ? $t + 1 : ($t > 1 ? $t - 1 : $t);

            return match (true) {
                $t < 1 / 6 => $p + ($q - $p) * 6 * $t,
                $t < 1 / 2 => $q,
                $t < 2 / 3 => $p + ($q - $p) * (2 / 3 - $t) * 6,
                default => $p,
            };
        };

        return sprintf('#%02x%02x%02x', (int) round($f($h + 1 / 3) * 255), (int) round($f($h) * 255), (int) round($f($h - 1 / 3) * 255));
    }
}
