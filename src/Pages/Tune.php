<?php

namespace Forumwright\Pages;

use Forumwright\Settings\Theme;

/**
 * "Fine tuning" (Pro): one list of measures for letters, sizes, room, colors, buttons and cards, for a whole page (Look) and
 * for a single block (Design), whose values win. Only what somebody chose becomes a rule: nothing chosen, nothing written,
 * and the page looks as pages.css has it.
 */
final class Tune
{
    /** Key => stack. The names are the build's (vite.config.js); a page loads only the ones it uses. */
    public const FONTS = [
        'instrument' => "'Instrument Sans'", 'inter' => "'Inter'", 'manrope' => "'Manrope'", 'geist' => "'Geist'", 'plex' => "'IBM Plex Sans'", 'grotesk' => "'Space Grotesk'", 'nunito' => "'Nunito'",
        'source-serif' => "'Source Serif 4',Georgia", 'lora' => "'Lora',Georgia", 'merriweather' => "'Merriweather',Georgia", 'fraunces' => "'Fraunces',Georgia",
    ];

    private const FROM = 700;

    private const TO = 1200;

    /** The colors, each for light and, when it should differ there, for dark. */
    private const COLORS = ['back', 'text', 'quiet', 'link', 'soft', 'line', 'card', 'card_text', 'card_quiet'];

    /**
     * A size, or two: one for small windows and one for large, and between which window widths it goes from one to the other.
     *
     * @return list<Field>
     */
    private static function size(string $name, float $min, float $max, string $now): array
    {
        $what = ['what' => __('forumwright::pages.tune_'.$name)];

        return [
            Field::number($name.'_max', $what['what'], $min, $max, .1, 'px', $now), Field::number($name.'_min', __('forumwright::pages.tune_small', $what), $min, $max, .1, 'px'),
            Field::number($name.'_from', __('forumwright::pages.tune_from'), 200, 2400, 1, 'px', (string) self::FROM)->whenSet($name.'_min'), Field::number($name.'_to', __('forumwright::pages.tune_to'), 200, 2400, 1, 'px', (string) self::TO)->whenSet($name.'_min'),
        ];
    }

    /** @return array<string, list<Field>> by group, as the editor shows them */
    public static function groups(): array
    {
        $w = fn (string $k): string => __('forumwright::pages.tune_'.$k);
        $fonts = ['' => $w('as_now')] + array_map(fn (string $stack): string => trim(explode(',', $stack)[0], "'"), self::FONTS);
        $yes = ['' => $w('as_now'), 'no' => $w('no'), 'yes' => $w('yes')];

        return [
            'letters' => [Field::choice('font', $w('font'), $fonts), Field::choice('head_font', $w('head_font'), $fonts), Field::number('head_weight', $w('head_weight'), 400, 900, 50, '', '700'), Field::choice('head_wrap', $w('head_wrap'), ['' => $w('as_now'), 'fill' => $w('wrap_fill')]), Field::choice('mac', $w('mac'), ['' => $w('as_now'), 'strong' => $w('mac_strong')])],
            'sizes' => [
                ...self::size('head', 18, 140, '42'),
                Field::number('head_line', $w('head_line'), .8, 1.8, .01, '', '1.08'), Field::number('head_space', $w('head_space'), -8, 8, .1, '%', '-2.8'),
                ...self::size('open', 24, 240, '88'),
                Field::number('open_line', $w('open_line'), .8, 1.8, .01, '', '0.98'), Field::number('open_space', $w('open_space'), -8, 8, .1, '%', '-4'),
                ...self::size('lead', 13, 36, '19'), Field::number('lead_line', $w('lead_line'), 1, 2.2, .01, '', '1.55'), Field::number('lead_width', $w('lead_width'), 8, 90, .1, 'em', '29.5'),
                Field::number('text_size', $w('text_size'), 13, 28, .1, 'px', '17'), Field::number('text_line', $w('text_line'), 1, 2.2, .01, '', '1.55'),
            ],
            'room' => [
                Field::number('width', $w('width'), 400, 1800, 1, 'px', '1096'), Field::number('side', $w('side'), 0, 120, 1, 'px', '32'), Field::number('side_share', $w('side_share'), 0, 15, .1, '%'),
                ...self::size('top', 0, 320, '84'), ...self::size('bottom', 0, 320, ''),
                Field::number('gap', $w('gap'), 0, 200, 1, 'px', '56'), Field::number('beside', $w('beside'), 160, 800, 1, 'px'),
                Field::number('cards_gap', $w('cards_gap'), 0, 80, 1, 'px', '22'), Field::number('cards_beside', $w('cards_beside'), 140, 800, 1, 'px'), Field::number('cards_most', $w('cards_most'), 1, 8, 1), Field::number('cards_top', $w('cards_top'), 0, 160, 1, 'px', '34'),
                Field::number('lead_top', $w('lead_top'), 0, 80, 1, 'px', '10'), Field::number('list_top', $w('list_top'), 0, 80, 1, 'px', '24'), Field::number('list_gap', $w('list_gap'), 0, 60, 1, 'px', '12'), Field::number('list_bottom', $w('list_bottom'), 0, 80, 1, 'px', '30'),
            ],
            'colors' => [...array_map(fn (string $c): Field => Field::color($c, $w($c === 'line' ? 'line_color' : $c)), self::COLORS), ...array_map(fn (string $c): Field => Field::color($c.'_dark', __('forumwright::pages.tune_in_dark', ['what' => $w($c === 'line' ? 'line_color' : $c)])), self::COLORS)],
            'buttons' => [
                Field::number('button_height', $w('button_height'), 32, 80, .1, 'px', '52'), Field::number('button_size', $w('button_size'), 12, 24, .1, 'px', '17'), Field::number('button_weight', $w('button_weight'), 400, 900, 50, '', '700'),
                Field::number('button_side', $w('button_side'), 8, 80, 1, 'px', '26'), Field::number('button_round', $w('button_round'), 0, 99, 1, 'px', '99'), Field::choice('button_full', $w('button_full'), $yes),
            ],
            'cards' => [
                Field::number('card_round', $w('card_round'), 0, 60, 1, 'px'), ...self::size('card_room', 4, 80, '28'), Field::number('card_title', $w('card_title'), 13, 48, .1, 'px', '22'), Field::number('card_title_weight', $w('card_title_weight'), 400, 900, 50, '', '700'), Field::number('card_title_line', $w('card_title_line'), .8, 1.8, .01, '', '1.2'),
                ...self::size('card_words', 11, 28, '17'), Field::number('card_words_line', $w('card_words_line'), 1, 2.2, .01, '', '1.55'), Field::number('icon_size', $w('icon_size'), 20, 120, 1, 'px', '54'), Field::number('icon_round', $w('icon_round'), 0, 60, 1, 'px', '16'), Field::number('icon_gap', $w('icon_gap'), 0, 60, 1, 'px', '20'), Field::number('title_gap', $w('title_gap'), 0, 40, 1, 'px', '6'),
                Field::choice('card_line', $w('card_line'), ['' => $w('as_now'), 'no' => $w('no'), 'inside' => $w('line_inside')]), Field::choice('card_shadow', $w('card_shadow'), ['' => $w('as_now'), 'none' => $w('shadow_none'), 'soft' => $w('shadow_soft'), 'strong' => $w('shadow_strong')]), Field::choice('card_icons', $w('card_icons'), $yes),
            ],
        ];
    }

    /** @return array<string, mixed>|null only what was chosen */
    public static function clean(mixed $v): ?array
    {
        $t = is_array($v) ? array_filter(Field::cleanAll(array_merge(...array_values(self::groups())), $v), fn (mixed $x): bool => $x !== '' && $x !== null) : [];

        return $t === [] ? null : $t;
    }

    /**
     * The rules for what was chosen.
     *
     * @param  array<string, mixed>|null  $t
     * @param  string|null  $block  a block's id, or null for the whole page
     * @param  array{light: string|null, dark: string|null}  $on  what the words stand on where no background was chosen; null when it's a picture
     */
    public static function css(?array $t, ?string $block, array $on): string
    {
        if ($t === null) {
            return '';
        }
        $all = $block === null ? '.pb.pb' : '#b-'.$block;
        // A page's own room and colors are for ordinary blocks; an opening, a closing band or a colored block keeps its own.
        $own = $block === null ? '.pb.pb .pb-s:not(.pb-opening,.pb-welcome,.pb-join,.pb-countdown,.pb-numbers.is-row,.is-say,.pb-own)' : $all;
        $plain = $block === null ? $own.'.on-page' : $all;
        $px = fn (string $k): ?string => isset($t[$k]) ? self::n($t[$k]).'px' : null;
        $grows = fn (string $k): ?string => isset($t[$k.'_min'], $t[$k.'_max']) ? self::between($t[$k.'_min'], $t[$k.'_max'], $t[$k.'_from'] ?? self::FROM, $t[$k.'_to'] ?? self::TO) : ($px($k.'_max') ?? $px($k.'_min'));
        $em = fn (string $k): ?string => isset($t[$k]) ? self::n($t[$k] / 100, 4).'em' : null;
        $font = fn (string $k): ?string => isset($t[$k]) ? self::FONTS[$t[$k]].',ui-sans-serif,system-ui,sans-serif' : null;
        $side = isset($t['side_share']) ? 'max('.($px('side') ?? '16px').','.self::n($t['side_share']).'vw)' : $px('side');
        $beside = fn (string $k): ?string => isset($t[$k]) ? 'repeat(auto-fit,minmax(min(100%,'.self::n($t[$k]).'px),1fr))' : null;

        // As many cards beside each other as have that room, but no more than so many.
        $gap = self::n($t['cards_gap'] ?? 22).'px';
        $most = isset($t['cards_most']) ? 'calc((100% - '.($t['cards_most'] - 1).' * '.$gap.') / '.$t['cards_most'].')' : null;
        $cards = $most === null ? $beside('cards_beside') : 'repeat(auto-fit,minmax(min(100%,max('.($px('cards_beside') ?? '0px').','.$most.')),1fr))';
        $shadow = ['none' => 'none', 'soft' => '0 1px 2px rgb(12 30 26 / .05),0 10px 26px -14px rgb(12 30 26 / .18)', 'strong' => '0 2px 6px rgb(12 30 26 / .08),0 34px 70px -28px rgb(10 24 40 / .45)'][$t['card_shadow'] ?? ''] ?? null;
        $inside = ($t['card_line'] ?? '') === 'inside';

        $css = self::rule($all, ['font-family' => $font('font'), '-webkit-font-smoothing' => isset($t['mac']) ? 'auto' : null, '--fw-font-head' => $font('head_font'), 'font-size' => $px('text_size'), 'line-height' => $t['text_line'] ?? null])
            .self::rule($all.' :is(h1,h2,h3)', ['font-weight' => $t['head_weight'] ?? null, 'text-wrap' => isset($t['head_wrap']) ? 'pretty' : null])
            .self::rule($all.' :is(.pb-h2,.pb-hx,.pb-hj)', ['--h' => $grows('head'), 'line-height' => $t['head_line'] ?? null, 'letter-spacing' => $em('head_space')])
            .self::rule($all.' :is(.pb-h0,.pb-h9)', ['--h' => $grows('open'), 'line-height' => $t['open_line'] ?? null, 'letter-spacing' => $em('open_space')])
            .self::rule($all.' :is(.pb-lead,.pb-lj,.pb-l0,.pb-l9)', ['font-size' => $grows('lead'), 'line-height' => $t['lead_line'] ?? null, 'max-width' => isset($t['lead_width']) ? self::n($t['lead_width']).'em' : null])
            .self::rule($all.' :is(.pb-prose,.pb-points,.pb-feat p)', ['font-size' => $px('text_size'), 'line-height' => $t['text_line'] ?? null])
            .self::rule($block === null ? $all.' .pb-w' : $all.'>.pb-w', ['max-width' => isset($t['width']) ? 'calc('.self::n($t['width']).'px + 2 * '.($side ?? '32px').')' : null, 'padding-inline' => $side])
            .self::rule($own, ['padding-block' => $grows('top'), 'padding-block-end' => $grows('bottom')])
            .self::rule($all.' .pb-split', ['gap' => $px('gap'), 'grid-template-columns' => $beside('beside')])
            .(isset($t['beside']) ? self::rule($block === null ? $all.' .pb-picture-text.is-right .pb-shot' : $all.'.is-right .pb-shot', ['order' => 2])
                // Screens on the left are on the left only while there's room for both; below each other, the words come first.
                .'@media (max-width:'.self::n(2 * $t['beside'] + ($t['gap'] ?? 56) + 2 * ($t['side'] ?? 32) - .02).'px){'.($block === null ? $all.' :is(.pb-screens,.pb-found,.pb-writing).is-left .pb-words' : $all.':is(.pb-screens,.pb-found,.pb-writing).is-left .pb-words').'{order:0;}}' : '') // below each other, too: the words first
            .self::rule($all.' :is(.pb-feats,.pb-g3,.pb-gs,.pb-wall)', ['gap' => $px('cards_gap'), 'grid-template-columns' => $cards])
            .self::rule($all.' .pb-head', ['margin-bottom' => $px('cards_top')])
            .self::rule($all.' :is(.pb-lead,.pb-lj,.pb-l0,.pb-l9)', ['margin-top' => isset($t['lead_top']) ? $px('lead_top').' !important' : null]) // pages.css says so, too
            .self::rule($all.' .pb-points', ['gap' => $px('list_gap'), 'margin-top' => isset($t['list_top']) ? $px('list_top').' !important' : null, 'margin-bottom' => isset($t['list_bottom']) ? $px('list_bottom').' !important' : null])
            .self::rule($all.' a.pb-b:not(.pb-bt,.pb-ch)', ['min-height' => $px('button_height'), 'font-size' => $px('button_size'), 'font-weight' => $t['button_weight'] ?? null, 'padding-inline' => $px('button_side'), 'border-radius' => $px('button_round'),
                'width' => ['no' => 'auto', 'yes' => '100%'][$t['button_full'] ?? ''] ?? null])
            .self::rule($all.' .pb-card', ['border-radius' => $px('card_round'), 'border' => $inside ? '0' : null, 'border-color' => ($t['card_line'] ?? '') === 'no' ? 'transparent' : null,
                'box-shadow' => $inside ? 'inset 0 0 0 1px var(--fw-line)'.(in_array($shadow, [null, 'none'], true) ? '' : ','.$shadow) : $shadow])
            .self::rule($all.' .pb-feat.pb-card', ['padding' => $grows('card_room')])
            .self::rule($all.' .pb-feat h3', ['font-size' => $px('card_title'), 'font-weight' => $t['card_title_weight'] ?? null, 'line-height' => $t['card_title_line'] ?? null, 'margin-top' => $px('icon_gap'), 'margin-bottom' => $px('title_gap')])
            .self::rule($all.' .pb-feat p', ['font-size' => $grows('card_words'), 'line-height' => $t['card_words_line'] ?? null])
            .self::rule($all.' .pb-ic', ['width' => $px('icon_size'), 'height' => $px('icon_size'), 'border-radius' => $px('icon_round')])
            .(($t['card_icons'] ?? '') === 'no' ? $all.' .pb-ic{display:none;}'.$all.' .pb-ic + * > h3{margin-top:0;}' : '');

        $light = self::colors($t, '', $on['light'])[0];
        $dark = self::colors($t, '_dark', $on['dark'])[0];
        $paint = fn (array $c): \Closure => fn (string $in): string => self::rule($in.$plain, ['background' => $c['back'] ?? null, '--pb-t' => $c['text'] ?? null, '--pb-m' => $c['quiet'] ?? null, '--pb-l' => $c['link'] ?? null, '--fw-accent' => $c['link'] ?? null,
            '--fw-on-accent' => isset($c['link']) ? Theme::textOn($c['link']) : null, '--fw-accent-soft' => $c['soft'] ?? (isset($c['link']) ? 'color-mix(in oklab,'.$c['link'].' 14%,transparent)' : null), '--fw-line' => $c['line'] ?? null])
            .self::rule($in.$plain.' .pb-card', ['--fw-surface' => $c['card'] ?? null, '--fw-text' => $c['card_text'] ?? null, '--fw-muted' => $c['card_quiet'] ?? null]);
        $css .= $paint($light)('');
        if ($dark !== $light) {
            $css .= $paint($dark)(':root[data-theme="dark"] ').(($rest = $paint($dark)(':root:not([data-theme="light"]) ')) === '' ? '' : '@media (prefers-color-scheme:dark){'.$rest.'}');
        }

        return $css;
    }

    /**
     * Colors nobody could read where they stand, and what they're drawn as instead: the editor says so.
     *
     * @param  array<string, mixed>|null  $t
     * @param  array{light: string|null, dark: string|null}  $on
     * @return list<array{field: string, dark: bool, chosen: string, drawn: string}>
     */
    public static function corrected(?array $t, array $on): array
    {
        $out = [];
        foreach ($t === null ? [] : ['' => $on['light'], '_dark' => $on['dark']] as $side => $under) {
            foreach (self::colors($t, $side, $under)[1] as $field => [$chosen, $drawn]) {
                $out[] = ['field' => $field, 'dark' => $side !== '', 'chosen' => $chosen, 'drawn' => $drawn];
            }
        }

        return $out;
    }

    /**
     * The font stacks a page needs, from its look and its blocks.
     *
     * @param  array<string, mixed>|null  $look
     * @param  array<mixed>  $blocks
     * @return list<string>
     */
    public static function fonts(?array $look, array $blocks): array
    {
        $keys = [];
        foreach ([$look, ...array_column(array_filter($blocks, 'is_array'), 'design')] as $of) {
            $keys = [...$keys, $of['tune']['font'] ?? null, $of['tune']['head_font'] ?? null];
        }

        return array_values(array_intersect_key(self::FONTS, array_flip(array_filter($keys))));
    }

    /**
     * What each color is in light ('') or dark ('_dark'): there the light one counts where none was chosen.
     *
     * @param  array<string, mixed>  $t
     * @return array{0: array<string, string>, 1: array<string, array{0: string, 1: string}>}
     */
    private static function colors(array $t, string $side, ?string $on): array
    {
        $c = $fixed = [];
        foreach (self::COLORS as $name) {
            $from = isset($t[$name.$side]) ? $name.$side : $name;
            if (! isset($t[$from])) {
                continue;
            }
            $under = in_array($name, ['text', 'quiet', 'link'], true) ? ($c['back'] ?? $on) : (in_array($name, ['card_text', 'card_quiet'], true) ? ($c['card'] ?? null) : null);
            $c[$name] = $under === null ? $t[$from] : Theme::readableOn($t[$from], $under);
            if ($under !== null && Theme::contrast($t[$from], $under) < 4.5) {
                $fixed[$from] = [$t[$from], $c[$name]];
            } else {
                $c[$name] = $t[$from]; // readable: exactly the one that was chosen
            }
        }

        return [$c, $fixed];
    }

    /** One size up to a window width, another from a second one on, and a straight line in between. */
    private static function between(int|float $small, int|float $large, int|float $from, int|float $to): string
    {
        [$from, $to] = [min($from, $to), max($from, $to)];
        $share = ($large - $small) / max(1, $to - $from) * 100;

        return 'clamp('.self::n(min($small, $large)).'px,calc('.self::n($small - $share * $from / 100).'px + '.self::n($share).'vw),'.self::n(max($small, $large)).'px)';
    }

    /** @param array<string, string|int|float|null> $set */
    private static function rule(string $of, array $set): string
    {
        $set = array_filter($set, fn (mixed $v): bool => $v !== null);

        return $set === [] ? '' : $of.'{'.implode('', array_map(fn (string $k, string|int|float $v): string => $k.':'.(is_string($v) ? $v : self::n($v)).';', array_keys($set), $set)).'}';
    }

    /** A number as CSS has it, whatever the server's language does with commas. */
    private static function n(int|float $v, int $places = 3): string
    {
        return rtrim(rtrim(number_format($v, $places, '.', ''), '0'), '.');
    }
}
