<?php

namespace Forumwright\Links;

use Carbon\CarbonImmutable;
use Forumwright\Settings\Theme;
use Illuminate\Support\Str;
use Throwable;

/**
 * What a page says about itself in its oEmbed description: a small JSON file that the page names. Ours may carry a few fields
 * more than the standard: up to six `numbers`, a short list (`items`), a `color`, a `main` word for the middle of the ring and
 * `as_of`. We take words, numbers and colors from it, never HTML, and draw them ourselves.
 */
final class OEmbed
{
    public const MOST = 6;

    /** For numbers without a color of their own. All of them stand out on the card's dark ground. */
    public const COLORS = ['#fb923c', '#7aa2ff', '#b794f6', '#4ade80', '#f9a8d4', '#fde047'];

    /** The card's dark ground. */
    public const GROUND = '#0a0f1c';

    /** Sites whose pages say too little, or too late, but that describe any page at one address. */
    private const KNOWN = [
        '~^https?://(?:(?:www|m|music)\.)?youtube\.com/(?:watch\?|shorts/|live/|playlist\?)|^https?://youtu\.be/[\w-]~i' => 'https://www.youtube.com/oembed?format=json&url=',
    ];

    /** Where to ask instead of reading the page itself, or null: read the page. */
    public static function instead(string $url): ?string
    {
        foreach (self::KNOWN as $pattern => $address) {
            if (preg_match($pattern, $url)) {
                return $address.rawurlencode($url);
            }
        }

        return null;
    }

    /**
     * @return array{title: ?string, by: ?string, site_name: ?string, images: list<string>, numbers: ?string}|null
     *                                                                                                             null when it isn't a description; numbers: cleaned, as JSON
     */
    public static function read(string $json, string $url): ?array
    {
        $said = json_decode($json, true, 8);
        if (! is_array($said) || array_is_list($said)) {
            return null;
        }
        $picture = is_string($said['thumbnail_url'] ?? null) ? SafeFetcher::resolve($url, $said['thumbnail_url']) : null;

        return [
            'title' => self::words($said['title'] ?? null, 195),
            'by' => self::words($said['author_name'] ?? null, 100),
            'site_name' => self::words($said['provider_name'] ?? null, 78),
            // YouTube names a small one with black bars; most videos have a large one beside it.
            'images' => $picture === null ? [] : array_values(array_unique([(string) preg_replace('~^(https://i\.ytimg\.com/vi/[\w-]+/)hqdefault\.jpg$~', '$1maxresdefault.jpg', $picture), $picture])),
            'numbers' => self::numbers($said),
        ];
    }

    /** @param array<mixed> $said */
    private static function numbers(array $said): ?string
    {
        $numbers = $items = [];
        foreach (is_array($said['numbers'] ?? null) ? $said['numbers'] : [] as $n) {
            $label = is_array($n) ? self::words($n['label'] ?? null, 30) : null;
            $value = is_array($n) ? $n['value'] ?? null : null;
            if ($label === null || ! (is_int($value) || is_float($value)) || ! is_finite((float) $value) || $value < 0 || $value > 1e12) {
                continue;
            }
            $numbers[] = ['label' => $label, 'value' => is_int($value) ? $value : round($value, 2), 'color' => self::seen($n['color'] ?? null) ?? self::COLORS[count($numbers)]];
            if (count($numbers) === self::MOST) {
                break;
            }
        }
        foreach (is_array($said['items'] ?? null) ? $said['items'] : [] as $item) {
            if (($item = self::words($item, 60)) !== null && count($items) < self::MOST) {
                $items[] = $item;
            }
        }
        if ($numbers === [] && $items === []) {
            return null;
        }
        $main = is_array($said['main'] ?? null) ? $said['main'] : [];
        $value = $main['value'] ?? null;
        $value = self::words(is_int($value) || is_float($value) ? (string) $value : $value, 7);
        $color = $said['color'] ?? null;

        return json_encode([
            'numbers' => $numbers, 'items' => $items,
            'main' => $value === null ? null : ['value' => $value, 'label' => self::words($main['label'] ?? null, 12) ?? ''],
            'color' => is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) ? strtolower($color) : null,
            'as_of' => self::when($said['as_of'] ?? null),
            // Whoever writes numbers for a card writes its words too: these go before the page's own.
            'title' => self::words($said['title'] ?? null, 195), 'about' => self::words($said['description'] ?? null, 295),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: null;
    }

    /** A dot nobody can see says nothing: lightened until it stands out from the dark ground (3 to 1). */
    private static function seen(mixed $color): ?string
    {
        if (! is_string($color) || ! preg_match('/^#[0-9a-f]{6}$/i', $color)) {
            return null;
        }
        for ($i = 0; $i < 20 && Theme::contrast($color, self::GROUND) < 3; $i++) {
            $color = Theme::mix('#ffffff', $color, .1);
        }

        return strtolower($color);
    }

    private static function when(mixed $at): ?string
    {
        try {
            $at = is_string($at) && preg_match('/^\d{4}-\d\d-\d\d/', $at) ? CarbonImmutable::parse($at)->utc() : null;
        } catch (Throwable) {
            return null;
        }

        return $at === null || $at->isFuture() || $at->year < 2000 ? null : $at->toIso8601String();
    }

    private static function words(mixed $s, int $most): ?string
    {
        if (! is_string($s) || ! mb_check_encoding($s, 'UTF-8')) {
            return null;
        }
        // Signs that turn the direction of everything after them go, too.
        $s = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', strip_tags($s))));

        return $s === '' ? null : Str::limit($s, $most, '…');
    }
}
