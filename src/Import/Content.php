<?php

namespace Forumwright\Import;

use Forumwright\Content\RichText;
use Illuminate\Support\Str;
use LengthException;

/**
 * Old forum posts to Forumwright's HTML. Flarum stores TextFormatter XML (<t>/<r>), whose text is the member's own
 * source: Markdown and BBCode. That source is rebuilt, mentions point at the new handles, BBCode becomes Markdown,
 * and Markdown becomes HTML, cleaned like anything posted here.
 */
final class Content
{
    /** @param array<string, string> $handles old display name or username (lowercase) => new handle */
    public static function fromFlarum(?string $xml, array $handles = []): string
    {
        $src = self::flarumSource((string) $xml);
        $src = self::mentions($src, $handles);

        return self::toHtml(self::bbcode($src));
    }

    /** TextFormatter XML → the text the member typed. */
    public static function flarumSource(string $xml): string
    {
        $xml = trim($xml);
        if ($xml === '' || ! preg_match('/^<[rt][\s>]/', $xml)) {
            return $xml; // plain text already
        }
        $xml = preg_replace('#<br\s*/?>#i', "\n", $xml) ?? $xml;
        $xml = preg_replace('#</p>\s*<p>#i', "\n\n", $xml) ?? $xml;
        // Images and links keep their address, which is in an attribute when the text is only the label.
        $xml = preg_replace_callback('#<IMG\b[^>]*\bsrc="([^"]*)"[^>]*>.*?</IMG>#is', fn ($m) => '![]('.html_entity_decode($m[1]).')', $xml) ?? $xml;

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_HTML5);
    }

    /**
     * @"Name"#p12 and @username become @handle (Forumwright links them).
     *
     * @param  array<string, string>  $handles
     */
    public static function mentions(string $src, array $handles): string
    {
        $src = preg_replace_callback('/@"([^"]+)"#[a-z]?\d+/u', function ($m) use ($handles) {
            $h = $handles[mb_strtolower($m[1])] ?? null;

            return $h ? '@'.$h : '@'.$m[1];
        }, $src) ?? $src;

        return preg_replace_callback('/(?<![\w@])@([A-Za-z0-9_-]{3,30})\b/', function ($m) use ($handles) {
            $h = $handles[mb_strtolower($m[1])] ?? null;

            return '@'.($h ?? $m[1]);
        }, $src) ?? $src;
    }

    /** phpBB: TextFormatter XML (3.2 and later), or older BBCode with its uid markers and comment-wrapped smilies and links. */
    /** @param array<string, string> $handles */
    public static function fromPhpbb(?string $text, string $uid = '', array $handles = []): string
    {
        $text = (string) $text;
        if (preg_match('/^<[rt][\s>]/', trim($text))) {
            return self::fromFlarum($text, $handles);
        }
        if ($uid !== '') {
            $text = str_replace(':'.$uid, '', $text);
        }
        $text = preg_replace('#<!-- s(\S+) --><img[^>]*alt="([^"]*)"[^>]*/?><!-- s\S+ -->#', '$2', $text) ?? $text;
        $text = preg_replace('#<!-- [mlwe] --><a[^>]*href="([^"]*)"[^>]*>.*?</a><!-- [mlwe] -->#s', '$1', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);

        return self::toHtml(self::bbcode(self::mentions($text, $handles)));
    }

    /**
     * XenForo: BBCode, with [USER=id]name[/USER] and [QUOTE="name, post: 1, member: 2"].
     *
     * @param  array<int, string>  $byId  old user id => new handle
     * @param  array<string, string>  $handles
     */
    public static function fromXenforo(?string $text, array $byId = [], array $handles = []): string
    {
        $text = (string) preg_replace_callback('#\[user=(\d+)\](.*?)\[/user\]#is', fn ($m) => '@'.($byId[(int) $m[1]] ?? ltrim($m[2], '@')), (string) $text);
        $text = (string) preg_replace('#\[quote="([^",\]]*)[^\]]*\]#i', '[quote]**$1:** ', $text);

        return self::toHtml(self::bbcode(self::mentions($text, $handles)));
    }

    /** Discourse: Markdown (the raw text), with [quote="name, post:1, topic:2"] blocks and upload:// links. */
    /** @param array<string, string> $handles */
    public static function fromDiscourse(?string $raw, array $handles = []): string
    {
        $text = (string) preg_replace('#\[quote="([^",\]]*)[^\]]*\]#i', '[quote]**$1:** ', (string) $raw);
        $text = (string) preg_replace('#!?\[([^\]]*)\]\(upload://[^)]*\)#', '$1', $text);
        $text = (string) preg_replace('#\[/?(?:details|poll)[^\]]*\]#i', '', $text);

        return self::toHtml(self::bbcode(self::mentions($text, $handles)));
    }

    /** The common BBCode, as Markdown. Anything else stays as written. */
    public static function bbcode(string $s): string
    {
        $rules = [
            '#\[b\](.*?)\[/b\]#is' => '**$1**', '#\[i\](.*?)\[/i\]#is' => '*$1*', '#\[s\](.*?)\[/s\]#is' => '~~$1~~',
            '#\[u\](.*?)\[/u\]#is' => '$1', '#\[url=["\']?([^\]"\']+)["\']?\](.*?)\[/url\]#is' => '[$2]($1)', '#\[url(?: [^\]]*)?\](.*?)\[/url\]#is' => '<$1>',
            '#\[img\](.*?)\[/img\]#is' => '![]($1)', '#\[code(?:=[^\]]*)?\](.*?)\[/code\]#is' => "```\n$1\n```", '#\[icode\](.*?)\[/icode\]#is' => '`$1`', '#\[(?:plain|spoiler(?:=[^\]]*)?|indent)\](.*?)\[/(?:plain|spoiler|indent)\]#is' => '$1',
            '#\[media=youtube\](.*?)\[/media\]#is' => '<https://youtu.be/$1>', '#\[attach[^\]]*\].*?\[/attach\]#is' => '', '#\[hr\]#i' => "\n---\n",
            '#\[(?:center|left|right|size=[^\]]*|color=[^\]]*|font=[^\]]*)\](.*?)\[/(?:center|left|right|size|color|font)\]#is' => '$1',
            '#\[quote(?:=[^\]]*)?\](.*?)\[/quote\]#is' => "\n> $1\n", '#\[\*\]#' => '- ', '#\[/?list(?:=[^\]]*)?\]#i' => '',
        ];
        for ($i = 0; $i < 3; $i++) { // nested tags
            foreach ($rules as $find => $put) {
                // Only up to the last closing tag: behind it nothing matches, and looking on from every tag left open takes ages.
                $end = strlen($s);
                if (preg_match('~\\\\\[/(?!\?)([a-z]*)~', $find, $m)) {
                    $last = strripos($s, '[/'.$m[1]);
                    if ($last === false) {
                        continue;
                    }
                    $end = (strpos($s, ']', $last) ?: $end - 1) + 1;
                }
                $s = (preg_replace($find, $put, substr($s, 0, $end)) ?? substr($s, 0, $end)).substr($s, $end);
            }
        }

        return $s;
    }

    public static function toHtml(string $markdown): string
    {
        // Pictures on the old forum's address: Forumwright shows only its own uploads, so they become links.
        $markdown = preg_replace('/!\[([^\]]*)\]\(([^)\s]+)\)/', '[$1 (picture)]($2)', $markdown) ?? $markdown;
        // Quotes and lists in each other have an end: a post of nothing but ">" takes all of PHP's memory otherwise.
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 50]);

        return trim(self::clean($html));
    }

    /** RichText::clean() stops reading at 500,000 bytes. A longer post comes over whole as plain text, never half. */
    private static function clean(string $html): string
    {
        if (strlen($html) > RichText::READS) {
            throw new LengthException('Too long to keep its formatting.');
        }

        return RichText::clean($html);
    }

    /** The words alone, for a post whose formatting can't be read: nothing of it is parsed. */
    public static function asWritten(?string $raw): string
    {
        $raw = (string) $raw;
        $text = trim(html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5));

        return $text === '' ? '' : '<p>'.str_replace("\n", '<br>', e(mb_strcut(mb_scrub($text), 0, 4_000_000))).'</p>';
    }
}
