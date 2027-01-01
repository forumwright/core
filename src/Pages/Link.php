<?php

namespace Forumwright\Pages;

use Forumwright\Settings\Settings;

/** Where a button leads: a place on the site by name (so it survives a changed address), one of its pages, or an address. */
final class Link
{
    public const PLACES = ['join' => 'register', 'signin' => 'login', 'discussions' => 'forumwright.discussions', 'groups' => 'forumwright.groups', 'courses' => 'forumwright.courses', 'feed' => 'forumwright.feed', 'search' => 'forumwright.search'];

    /** What may be stored: a known place, page:12, #part, /address, or an http(s), mailto or tel address. Anything else is dropped. */
    public static function clean(mixed $value): string
    {
        $v = is_string($value) ? trim($value) : '';
        if (isset(self::PLACES[$v]) || preg_match('/^page:\d{1,18}$/', $v)) {
            return $v;
        }
        if (str_starts_with($v, '#')) { // from a browser's address bar, other alphabets come as %E5%85%B3
            $v = rawurldecode($v);

            return preg_match('/^#[\p{L}\p{M}\p{N}_-]{1,60}$/u', $v) ? $v : '';
        }
        if (strlen($v) > 500 || preg_match('/[\x00-\x20\x7f\\\\]/', $v)) {
            return '';
        }

        return preg_match('~^(?:/(?!/)|https?://[^/]|mailto:[^/]|tel:[+\d])~i', $v) ? $v : '';
    }

    /** The address of a part of a page: letters of every alphabet, numbers and dashes. The editor's field does the same. */
    public static function part(mixed $value): string
    {
        $v = is_string($value) ? mb_strtolower(\Normalizer::normalize($value) ?: '') : '';

        return trim(mb_substr(trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', $v) ?? '', '-'), 0, 40), '-');
    }

    public static function href(string $value): string
    {
        if (isset(self::PLACES[$value])) {
            return route(self::PLACES[$value]);
        }
        if (str_starts_with($value, 'page:')) {
            $own = app(OwnAddress::class)->of((int) substr($value, 5));
            if ($own !== null) {
                return $own.($own === OwnAddress::origin($own) ? '/' : '');
            }
            $slug = array_search((int) substr($value, 5), (array) (app(Settings::class)->get(Pages::INDEX, [])['map'] ?? []), true);

            return $slug === false ? route('forumwright.home') : url('/'.$slug);
        }

        return str_starts_with($value, '/') ? url($value) : $value;
    }

    /** Whether it leaves the site: those open in a new tab. */
    public static function outside(string $href): bool
    {
        $host = parse_url($href, PHP_URL_HOST);

        return is_string($host) && $host !== parse_url((string) config('app.url'), PHP_URL_HOST) && $host !== request()->getHost();
    }
}
