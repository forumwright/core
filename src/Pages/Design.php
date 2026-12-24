<?php

namespace Forumwright\Pages;

/**
 * How a block is dressed (the Pro Design tab): its own background, the shape of its bottom edge, its room and how it
 * comes in. Drawn by core, so pages keep their look when Pro lapses.
 */
final class Design
{
    /** Paths in a 1280 by 150 box; what's under the line is the next block's color. */
    public const EDGES = [
        'ridge' => 'M0 150V96l70-34 60 26 92-58 66 44 84-30 80 50 110-64 74 44 98-38 80 46 96-54 84 44 92-32 78 46 116-50V150z',
        'slope' => 'M0 150V108L1280 12V150z',
        'curve' => 'M0 150V22C330 150 950 150 1280 22V150z',
    ];

    /** @return list<Field> */
    public static function fields(): array
    {
        $w = fn (string $k): string => __('forumwright::pages.design_'.$k);

        return [
            Field::choice('bg', $w('bg'), ['' => $w('bg_plain'), 'picture' => $w('bg_picture'), 'gradient' => $w('bg_gradient'), 'pattern' => $w('bg_pattern'), 'color' => $w('bg_color')]),
            Field::picture('picture', $w('bg_picture'))->when('bg', 'picture'),
            Field::color('one', $w('color_one'))->when('bg', 'gradient', 'pattern', 'color'),
            Field::color('two', $w('color_two'))->when('bg', 'gradient', 'pattern'),
            Field::choice('pattern', $w('pattern'), ['stars' => $w('pattern_stars'), 'dots' => $w('pattern_dots'), 'grid' => $w('pattern_grid'), 'lines' => $w('pattern_lines')])->when('bg', 'pattern'),
            Field::slider('shade', $w('shade'), 0, 100)->when('bg', 'picture', 'gradient', 'pattern'),
            Field::choice('words', $w('words'), ['light' => $w('words_light'), 'dark' => $w('words_dark')])->when('bg', 'picture', 'gradient', 'pattern', 'color'),
            Field::choice('edge', $w('edge'), ['' => $w('edge_straight'), 'ridge' => $w('edge_ridge'), 'slope' => $w('edge_slope'), 'curve' => $w('edge_curve')]),
            Field::toggle('line', $w('edge_line'))->when('edge', 'ridge', 'slope', 'curve'),
            Field::choice('space', $w('space'), ['' => $w('space_normal'), 'tight' => $w('space_tight'), 'roomy' => $w('space_roomy')]),
            Field::choice('width', $w('width'), ['' => $w('width_normal'), 'narrow' => $w('width_narrow'), 'wide' => $w('width_wide')]),
            Field::choice('enter', $w('enter'), ['' => $w('enter_none'), 'fade' => $w('enter_fade'), 'rise' => $w('enter_rise')]),
        ];
    }

    /** @return array<string, mixed>|null only what differs from a plain block */
    public static function clean(mixed $v): ?array
    {
        if (! is_array($v)) {
            return null;
        }
        $d = array_filter(Field::cleanAll(self::fields(), $v), fn (mixed $x): bool => $x !== '' && $x !== null && $x !== false);
        if (! isset($d['bg'])) {
            unset($d['picture'], $d['one'], $d['two'], $d['pattern'], $d['shade'], $d['words']);
        }
        if (! isset($d['edge'])) {
            unset($d['line']);
        }

        return $d === [] ? null : $d;
    }

    /** @param array<string, mixed> $d */
    public static function classes(array $d): string
    {
        $out = '';
        foreach (['space', 'width', 'enter'] as $k) {
            $out .= isset($d[$k]) ? ' pb-'.$k.'-'.$d[$k] : '';
        }

        return $out.(isset($d['bg']) ? ' pb-own pb-words-'.($d['words'] ?? 'light') : '').(isset($d['edge']) ? ' pb-edged' : '');
    }

    /** @param array<string, mixed> $d */
    public static function back(array $d, Pictures $pictures, bool $first): string
    {
        if (! isset($d['bg'])) {
            return '';
        }
        [$one, $two] = [$d['one'] ?? '#1a1147', $d['two'] ?? 'var(--fw-accent)'];
        $shade = $d['bg'] === 'color' ? '' : '<span class="pb-shade" style="opacity:'.round(($d['shade'] ?? 0) / 100, 2).'"></span>';
        $inner = match ($d['bg']) {
            'picture' => (string) $pictures->img($d['picture'] ?? null, '100vw', $first),
            'gradient' => '<span style="background:linear-gradient(150deg,'.$one.','.$two.')"></span>',
            'pattern' => '<span class="pb-pat-'.($d['pattern'] ?? 'stars').'" style="background-color:'.$one.';--pb-mark:'.$two.'"></span>',
            default => '<span style="background:'.$one.'"></span>',
        };

        return '<div class="pb-back" aria-hidden="true">'.$inner.$shade.'</div>';
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  string  $under  the next block's background, as CSS
     */
    public static function edge(array $d, string $under): string
    {
        $path = self::EDGES[$d['edge'] ?? ''] ?? null;
        if ($path === null) {
            return '';
        }

        return '<svg class="pb-edge" viewBox="0 0 1280 150" preserveAspectRatio="none" aria-hidden="true">'
            .(isset($d['line']) ? '<path d="'.$path.'" fill="var(--fw-accent)" transform="translate(0 -20)"/>' : '').'<path d="'.$path.'" style="fill:'.$under.'"/></svg>';
    }
}
