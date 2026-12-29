<?php

namespace Forumwright\Pages;

use Forumwright\Settings\Theme;

/**
 * A page's own look (Pro): always light or dark, its own main color, background and headline face. It only sets the
 * same --fw-* properties the theme sets, each checked to be readable, so every block and the menu follow it.
 */
final class Look
{
    /** Headline faces, bundled at build time like the theme's. */
    public const FACES = ['poster' => "'Big Shoulders Display','Arial Narrow'", 'bold' => "'Bricolage Grotesque'", 'round' => "'Gabarito'", 'book' => "'Source Serif 4',Georgia"];

    /** The site's own background (--fw-bg in app.css). A test compares them. */
    public const SITE = ['light' => '#f6f7f9', 'dark' => '#0f141c'];

    /** @return list<Field> */
    public static function fields(): array
    {
        $w = fn (string $k): string => __('forumwright::pages.look_'.$k);

        return [
            Field::choice('scheme', $w('scheme'), ['' => $w('scheme_site'), 'dark' => $w('scheme_dark'), 'light' => $w('scheme_light')]),
            Field::color('accent', $w('accent')),
            Field::color('bg', $w('bg')),
            Field::choice('face', $w('face'), ['' => $w('face_site'), 'poster' => $w('face_poster'), 'bold' => $w('face_bold'), 'round' => $w('face_round'), 'book' => $w('face_book')]),
            Field::toggle('over', $w('over')),
            Field::toggle('bar', $w('bar')),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function clean(mixed $v): ?array
    {
        $l = is_array($v) ? array_filter(Field::cleanAll(self::fields(), $v) + ['tune' => Tune::clean($v['tune'] ?? null)], fn (mixed $x): bool => $x !== '' && $x !== null && $x !== false) : [];

        return $l === [] ? null : $l;
    }

    /**
     * 'light' or 'dark' when the page is always that, or null.
     *
     * @param  array<string, mixed>|null  $look
     */
    public static function scheme(?array $look): ?string
    {
        // A background of its own decides: light words on a dark page, whatever was picked.
        return isset($look['bg']) ? (Theme::luminance($look['bg']) < .2 ? 'dark' : 'light') : ($look['scheme'] ?? null);
    }

    /** @param array<string, mixed>|null $look */
    public static function css(?array $look): string
    {
        if ($look === null) {
            return '';
        }
        $light = $dark = [];
        if (isset($look['bg'])) {
            $bg = $look['bg'];
            $isDark = self::scheme($look) === 'dark';
            [$ink, $surface] = $isDark ? [Theme::mix('#ffffff', $bg, .93), Theme::mix('#ffffff', $bg, .06)] : [Theme::mix($look['accent'] ?? '#000000', '#000000', .42), '#ffffff'];
            if (Theme::contrast($ink, $bg) < 7) { // a mid-tone background
                $ink = $isDark ? '#ffffff' : '#000000';
            }
            $muted = Theme::mix($ink, $bg, .72);
            while (Theme::contrast($muted, $bg) < 4.6 && $muted !== $ink) {
                $muted = Theme::contrast(Theme::mix($ink, $muted, .3), $bg) > Theme::contrast($muted, $bg) ? Theme::mix($ink, $muted, .3) : $ink;
            }
            $set = ['bg' => $bg, 'surface' => $surface, 'text' => $ink, 'muted' => $muted, 'line' => Theme::mix($ink, $bg, .16), 'dark' => $isDark ? Theme::mix('#000000', $bg, .45) : $ink];
            $light = $dark = $set;
        }
        if (isset($look['accent']) || isset($look['bg'])) {
            $accent = $look['accent'] ?? app(Theme::class)->values()['accent'];
            foreach (['light' => '#ffffff', 'dark' => '#171e29'] as $side => $surface) {
                $on = $look['bg'] ?? $surface;
                $tones = Theme::tones($accent, $on, $muted ?? Theme::GRAY[$side], $side === 'light' ? 12 : 20);
                $words = Theme::contrast($tones['on-accent'], $tones['accent']) < 4.5 ? '#000000' : $tones['on-accent']; // the usual near-black isn't dark enough on some mid tones
                // The color that stands out on a dark part of the page: the accent, or the page's own when that's the bright one.
                $pop = isset($look['bg']) && Theme::luminance($accent) < .1 && Theme::luminance($look['bg']) < .9 ? $look['bg'] : $accent;
                $set = ['pop' => Theme::readableOn($pop, '#14181f'), 'on-accent' => $words] + $tones;
                $side === 'light' ? $light += $set : $dark += $set;
            }
        }
        $vars = fn (array $s): string => implode('', array_map(fn (string $k, string $c): string => (in_array($k, ['dark', 'pop'], true) ? '--pb-'.$k.':' : '--fw-'.$k.':').$c.';', array_keys($s), $s));
        $css = isset($look['face']) ? '.pb{--fw-font-head:'.self::FACES[$look['face']].',ui-sans-serif,system-ui,sans-serif;}' : '';
        $scheme = self::scheme($look);
        $css .= isset($look['bg']) ? '.fw-header{background:var(--fw-bg);border-color:transparent;}' : ''; // the menu is part of the page
        // As specific as the theme's own rules, and after them.
        if ($light !== [] && $scheme !== 'dark') {
            $css .= ':root,:root[data-theme]{'.$vars($light).'}';
        }
        if ($dark !== [] && $scheme !== 'light') {
            $css .= ($scheme === 'dark' ? ':root,' : '').':root[data-theme="dark"]{'.$vars($dark).'}';
            $css .= $scheme === null ? '@media (prefers-color-scheme:dark){:root:not([data-theme="light"]){'.$vars($dark).'}}' : '';
        }

        return $css.Tune::css($look['tune'] ?? null, null, self::grounds($look));
    }

    /**
     * What an ordinary block stands on, in light and in dark.
     *
     * @param  array<string, mixed>|null  $look
     * @return array{light: string, dark: string}
     */
    public static function grounds(?array $look): array
    {
        $bg = $look['tune']['back'] ?? $look['bg'] ?? null;

        return ['light' => $bg ?? self::SITE['light'], 'dark' => $look['tune']['back_dark'] ?? $bg ?? self::SITE['dark']];
    }
}
