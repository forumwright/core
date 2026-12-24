<?php

namespace Forumwright\Messaging;

use Illuminate\Support\HtmlString;

/**
 * Message text → safe HTML: everything is escaped first, then **bold** and bare links are turned on.
 * Nothing a member types can become markup of its own.
 */
final class MessageFormatter
{
    public const URL = '~\bhttps?://[^\s<>"\']{2,2000}~iu';

    public static function hasLink(string $text): bool
    {
        return (bool) preg_match(self::URL, $text) || (bool) preg_match('~\bwww\.[a-z0-9-]+\.[a-z]{2,}~i', $text);
    }

    /** The same text with the formatting marks taken out, for excerpts and previews (escape it when printing). */
    public static function plain(string $text): string
    {
        return trim((string) preg_replace(['~\*\*(.+?)\*\*~su', '~\s+~u'], ['$1', ' '], $text));
    }

    public static function toHtml(string $text): HtmlString
    {
        $html = e($text);
        $html = (string) preg_replace('~\*\*(.+?)\*\*~su', '<strong>$1</strong>', $html);
        $html = (string) preg_replace_callback('~\bhttps?://[^\s<>"]{2,2000}~iu', function (array $m): string {
            $url = rtrim($m[0], '.,;:!?)');
            $tail = substr($m[0], strlen($url));

            return '<a href="'.$url.'" rel="nofollow ugc noopener noreferrer" target="_blank">'.$url.'</a>'.$tail;
        }, $html);

        return new HtmlString($html);
    }
}
