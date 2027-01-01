<?php

namespace Forumwright\Menu;

use Illuminate\Support\HtmlString;

/** The owner's own words in the footer: plain text, in which an email address and a web address can be pressed, and ":year" is this year. */
final class Words
{
    private const FOUND = '~https?://[^\s<>"\']*[^\s<>"\'.,;:!?)\]]|[\w.+-]+@[\w-]+(?:\.[\w-]+)*\.\p{L}{2,}~iu';

    public static function linked(string $words): HtmlString
    {
        $words = (string) preg_replace('/:year(?![\p{L}\p{N}_])/u', (string) now((string) config('app.timezone'))->year, $words);
        $html = '';
        $at = 0;
        preg_match_all(self::FOUND, $words, $found, PREG_OFFSET_CAPTURE);
        foreach ($found[0] as [$link, $from]) {
            $web = preg_match('~^https?://~i', $link) === 1;
            $html .= e(substr($words, $at, $from - $at)).'<a href="'.e($web ? $link : 'mailto:'.$link).'">'.e($web ? (string) preg_replace('~^https?://|/$~i', '', $link) : $link).'</a>';
            $at = $from + strlen($link);
        }

        return new HtmlString($html.e(substr($words, $at)));
    }
}
