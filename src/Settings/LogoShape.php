<?php

namespace Forumwright\Settings;

/** How wide a logo stands in the header: 28 pixels high there, and never wider than MOST (partials/header.blade.php has the same numbers). */
final class LogoShape
{
    public const HIGH = 28;

    public const MOST = 224.0;

    /** What nobody can tell the shape of counts as MOST. */
    public static function width(string $file): float
    {
        [$w, $h] = self::size($file) ?? [self::MOST, self::HIGH];

        return min(self::MOST, round(self::HIGH * $w / $h, 1));
    }

    /** @return array{float, float}|null */
    private static function size(string $file): ?array
    {
        $is = @getimagesizefromstring($file);
        if ($is !== false && $is[0] > 0 && $is[1] > 0 && $is[2] !== (defined('IMAGETYPE_SVG') ? constant('IMAGETYPE_SVG') : -1)) {
            return [(float) $is[0], (float) $is[1]];
        }
        if (preg_match('/<svg\b[^>]*>/i', substr($file, 0, 65536), $tag) !== 1) {
            return null;
        }
        // Its own width and height, when they're lengths; otherwise the shape of its picture, as a browser does it.
        $of = fn (string $name): ?float => preg_match('/\s'.$name.'\s*=\s*["\']\s*([\d.]+)\s*(?:px)?\s*["\']/i', $tag[0], $m) === 1 && (float) $m[1] > 0 ? (float) $m[1] : null;
        if ($of('width') !== null && $of('height') !== null) {
            return [$of('width'), $of('height')];
        }

        return preg_match('/\sviewBox\s*=\s*["\']\s*[-\d.e]+[\s,]+[-\d.e]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*["\']/i', $tag[0], $m) === 1 && (float) $m[1] > 0 && (float) $m[2] > 0 ? [(float) $m[1], (float) $m[2]] : null;
    }
}
