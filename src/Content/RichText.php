<?php

namespace Forumwright\Content;

use Forumwright\Embeds\Embeds;
use Forumwright\Support\Pro;
use Illuminate\Support\HtmlString;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Posts and replies are rich text: the editor's own HTML, cleaned on the way in against an allow-list
 * (paragraphs, bold, italic, underline, strikethrough, highlights in four fixed colors, headings, quotes, lists,
 * checklists, code, links). Anything else is removed
 * (scripts, styles, event handlers, images, iframes), links keep only http(s), mailto and relative addresses,
 * and outside links get nofollow ugc and open in a new tab. Stored clean, so pages print it as is.
 * Text typed without the editor (no JavaScript) becomes paragraphs and links the same way.
 */
final class RichText
{
    private static ?HtmlSanitizer $sanitizer = null;

    /** The marker's colors: a fixed list, never a style from the browser. The same list as resources/js/editor-marks.js. */
    public const COLORS = ['yellow', 'green', 'blue', 'pink'];

    /** Bytes that fit a TEXT column (64 KB on MySQL and MariaDB). */
    public const FITS = 65_000;

    /** Bytes the cleaner reads: it leaves the rest out, so what's longer has to be refused before it gets here. */
    public const READS = 500_000;

    /** Characters of HTML from another site: PHP's parser takes seconds over long text with lists deep inside each other. */
    private const LONGEST_FROM_OUTSIDE = 100_000;

    /** Without Pro, how many changed highlights are compared with the old ones word by word, and how long they may be. */
    private const COMPARED = 100;

    private const COMPARED_LENGTH = 5000;

    /**
     * What a member wrote: clean(), with their highlights where the site has the marker (Pro). Without it new ones are
     * dropped (the words stay), but the ones $before already had are kept, so editing an old post never loses them.
     */
    public static function written(string $input, string $before = ''): string
    {
        return self::cleaned($input, app(Pro::class)->has('highlighting') ? null : self::highlights($before));
    }

    /** The words alone, as much of them as search needs and its column holds. */
    public static function forSearch(string $html): string
    {
        return mb_strcut(self::plain($html), 0, self::FITS);
    }

    /** Whether another site's words are too long to even look at. Ask this before clean(), wherever they came from. */
    public static function tooLong(mixed $input): bool
    {
        return is_string($input) && mb_strlen($input) > self::LONGEST_FROM_OUTSIDE;
    }

    /** What a member wrote under some words they picked to quote (the "Quote" and "Ask" of the selection menu). */
    public static function quoting(string $quote, string $body): string
    {
        $lines = array_filter(array_map(trim(...), explode("\n", mb_substr($quote, 0, 4000))), fn (string $l) => $l !== '');
        $body = self::written($body);

        return $lines === [] || $body === '' ? $body : '<blockquote>'.implode('', array_map(fn (string $l) => '<p>'.e($l).'</p>', $lines)).'</blockquote>'.$body;
    }

    /**
     * Clean HTML from anywhere, or plain text from a browser without JavaScript. Highlights don't come along.
     * Text that was fetched or imported: refuse more than 100,000 characters BEFORE this. PHP's own parser needs half a
     * minute for lists in lists of 500,000.
     */
    public static function clean(string $input): string
    {
        return self::cleaned($input, []);
    }

    /** @param list<array{string, string}>|null $highlights the highlights that may stay (color, words); null: any */
    private static function cleaned(string $input, ?array $highlights): string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }
        $html = self::looksLikeHtml($input) ? self::normalise($input) : self::fromPlainText($input);
        $html = self::checklists(self::markers(self::sanitizer()->sanitize($html), $highlights));
        $html = self::markOutsideLinks(self::choices($html));
        $html = self::ownPicturesOnly($html);

        // An editor that was emptied sends <p></p>: nothing to keep (a picture on its own is something).
        return self::plain($html) === '' && ! str_contains($html, '<img') ? '' : trim($html);
    }

    /**
     * Pictures in a body are only ever our own (/i/{id}/{token}): any other image goes, so nobody can track readers
     * with a picture from their server. Ours load lazily, with their size, so the page doesn't jump. An article's can
     * have a second one for dark pages ($dark).
     */
    public static function ownPicturesOnly(string $html, bool $dark = false): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        return (string) preg_replace_callback('~<img\b[^>]*>~i', function (array $m) use ($dark) {
            preg_match('~\ssrc="([^"]*)"~', $m[0], $src);
            if (! preg_match(InlineImages::SRC, html_entity_decode($src[1] ?? '', ENT_QUOTES))) {
                return '';
            }
            preg_match('~\swidth="(\d{1,4})"~', $m[0], $w);
            preg_match('~\sheight="(\d{1,4})"~', $m[0], $h);
            preg_match('~\salt="([^"]*)"~', $m[0], $alt);
            $other = $dark && preg_match('~\sdata-dark="([^"]*)"~', $m[0], $d) && preg_match(InlineImages::SRC, html_entity_decode($d[1], ENT_QUOTES))
                && preg_match('~\sdata-dark-size="(\d{1,4}x\d{1,4})"~', $m[0], $size) ? ' data-dark="'.html_entity_decode($d[1], ENT_QUOTES).'" data-dark-size="'.$size[1].'"' : '';

            return '<img src="'.html_entity_decode($src[1], ENT_QUOTES).'"'.$other.' alt="'.($alt[1] ?? '').'"'
                .(isset($w[1]) ? ' width="'.$w[1].'"' : '').(isset($h[1]) ? ' height="'.$h[1].'"' : '').' loading="lazy" decoding="async">';
        }, $html);
    }

    /**
     * Keeps a highlight only in one of the colors, and only where it may stay; the others are unwrapped, also one inside
     * another. The text is read once, however many there are.
     *
     * @param  list<array{string, string}>|null  $allowed
     */
    private static function markers(string $html, ?array $allowed): string
    {
        if (! str_contains($html, '<mark')) {
            return $html;
        }
        if ($allowed === []) {
            return (string) preg_replace('~</?mark\b[^>]*>~', '', $html);
        }
        [$parts, $found] = self::marks($html);
        foreach ($allowed === null ? array_keys($found) : self::kept($found, $allowed) as $i) {
            [$color, , $start, $end] = $found[$i];
            $parts[$start] = '<mark data-color="'.$color.'">';
            $parts[$end] = '</mark>';
        }

        return implode('', $parts);
    }

    /** @return list<array{string, string}> the highlights in a stored body: color and words */
    private static function highlights(string $html): array
    {
        return str_contains($html, '<mark') ? array_map(fn (array $m): array => [$m[0], $m[1]], self::marks($html)[1]) : [];
    }

    /**
     * Cuts the text at its marks, leaving the tags out, and lists the outer ones that have one of the colors: color,
     * words, and where its two tags go.
     *
     * @return array{array<int, string>, list<array{string, string, int, int}>}
     */
    private static function marks(string $html): array
    {
        $parts = preg_split('~(<mark\b[^>]*>|</mark>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $found = [];
        $depth = 0;
        $outer = null; // the highlight being read: color, where it starts, how deep it is
        $words = '';
        foreach ($parts as $i => $part) {
            if ($part === '</mark>') {
                if ($outer !== null && $outer[2] === $depth) {
                    $found[] = [$outer[0], self::plain($words), $outer[1], $i];
                    $outer = null;
                }
                $depth--;
                $parts[$i] = '';
            } elseif (str_starts_with($part, '<mark')) {
                $depth++;
                if ($outer === null && ($color = self::color($part)) !== null) {
                    $outer = [$color, $i, $depth];
                    $words = '';
                }
                $parts[$i] = '';
            } elseif ($outer !== null) {
                $words .= $part;
            }
        }

        return [$parts, $found];
    }

    private static function color(string $tag): ?string
    {
        return preg_match('~\sdata-color="([a-z]+)"~', $tag, $m) && in_array($m[1], self::COLORS, true) ? $m[1] : null;
    }

    /**
     * Which highlights were there before: the same color on the same words, or else on most of them (a typo was fixed).
     * Each old one counts once. Only so many are compared word by word, so an edit is never slow.
     *
     * @param  list<array{string, string, int, int}>  $now
     * @param  list<array{string, string}>  $before
     * @return list<int>
     */
    private static function kept(array $now, array $before): array
    {
        $same = [];
        foreach ($before as $i => [$color, $words]) {
            $same[$color.' '.$words][] = $i;
        }
        $kept = $changed = [];
        foreach ($now as $i => [$color, $words]) {
            $key = $color.' '.$words;
            if (! empty($same[$key])) {
                unset($before[array_pop($same[$key])]);
                $kept[] = $i;
            } else {
                $changed[$i] = [$color, $words];
            }
        }

        $short = fn (array $marks): array => array_slice(array_filter($marks, fn (array $m): bool => strlen($m[1]) <= self::COMPARED_LENGTH), 0, self::COMPARED, true);
        $split = fn (array $m): array => [$m[0], array_flip(preg_split('/\s+/u', $m[1], -1, PREG_SPLIT_NO_EMPTY) ?: [])];
        $old = array_map($split, $short($before));
        foreach (array_map($split, $short($changed)) as $i => [$color, $words]) {
            $best = null;
            $most = .5;
            foreach ($old as $o => [$c, $w]) {
                $share = $c === $color ? count(array_intersect_key($w, $words)) / max(1, count($w), count($words)) : 0;
                if ($share >= $most) {
                    [$best, $most] = [$o, $share];
                }
            }
            if ($best !== null) {
                unset($old[$best]);
                $kept[] = $i;
            }
        }

        return $kept;
    }

    /** Checklists: the list and its lines keep only the two attributes the editor gives them, with a plain yes or no. */
    public static function checklists(string $html): string
    {
        if (! str_contains($html, ' data-')) {
            return $html;
        }

        return (string) preg_replace_callback('~<(ul|li)\b[^>]*>~', fn (array $m): string => match (true) {
            $m[1] === 'ul' && str_contains($m[0], ' data-type="taskList"') => '<ul data-type="taskList">',
            $m[1] === 'li' && str_contains($m[0], ' data-type="taskItem"') => '<li data-type="taskItem" data-checked="'.(str_contains($m[0], ' data-checked="true"') ? 'true' : 'false').'">',
            default => '<'.$m[1].'>',
        }, $html);
    }

    /**
     * For places that show only plain formatting (email, the fediverse, Bluesky): highlighted words without the color,
     * and a box in front of each line of a checklist. Takes cleaned HTML.
     */
    public static function elsewhere(string $html): string
    {
        $html = (string) preg_replace(['~</?mark\b[^>]*>~', '~(<a\b[^>]*) data-show="[a-z]+"~'], ['', '$1'], $html);
        $html = (string) preg_replace_callback('~<li data-type="taskItem" data-checked="(true|false)">(<p>)?~', fn (array $m): string => '<li>'.($m[2] ?? '').($m[1] === 'true' ? '☑ ' : '☐ '), $html);

        return str_replace('<ul data-type="taskList">', '<ul>', $html);
    }

    /** Stored rich text, ready to print (it was cleaned when it was saved). A checklist also says its ticks to a screen reader. */
    public static function render(string $html): HtmlString
    {
        if (str_contains($html, 'data-type="taskItem"')) {
            $html = (string) preg_replace_callback('~<li data-type="taskItem" data-checked="(true|false)">(<p>)?~', fn (array $m): string => $m[0].'<span class="sr-only">'.e(__('forumwright::ui.checklist_'.($m[1] === 'true' ? 'done' : 'to_do'))).' </span>', $html);
        }

        return new HtmlString($html);
    }

    /** Stands before the number of a source in what the AI helper wrote ("[1]"). Nobody sees it; without markup, the number goes. */
    public const NUMBER = "\u{2060}";

    /** The words without markup, for excerpts, slugs, meta descriptions and length checks. */
    public static function plain(string $html): string
    {
        $text = (string) preg_replace('~</(p|h[1-6]|li|blockquote|pre)>|<br\s*/?>~i', ' ', $html);
        $text = self::unnumbered(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5));

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Text without the numbers of the AI helper's sources: they're no part of what it says. */
    public static function unnumbered(string $text): string
    {
        return str_contains($text, self::NUMBER) ? (string) preg_replace('/\s?'.self::NUMBER.'\[\d{1,2}\]/u', '', $text) : $text;
    }

    /** Whether the text links anywhere (for "no links for new members"). */
    public static function hasLink(string $html): bool
    {
        // A mention (exactly <a href="/@name">@name</a>) isn't a link for the "can post links" rule; anything
        // else is, including a link to a profile with other words on it.
        $html = (string) preg_replace('~<a href="/(?:@|&#64;)([A-Za-z0-9_]{1,30})">(?:@|&#64;)\1</a>~i', '', $html);

        return stripos($html, '<a ') !== false || (bool) preg_match('~\bhttps?://|\bwww\.[a-z0-9-]+\.[a-z]{2,}~i', self::plain($html));
    }

    /**
     * Pasted markup mapped onto what the editor has, so its structure survives: h1 → h2, h4–h6 → h3, a div is a
     * paragraph, and table cells keep a space between them.
     */
    private static function normalise(string $html): string
    {
        return (string) preg_replace(
            ['~<(/?)h1\b~i', '~<(/?)h[4-6]\b~i', '~<(/?)div\b~i', '~</(td|th)>~i', '~</tr>~i'],
            ['<$1h2', '<$1h3', '<$1p', ' </$1>', '</tr> '],
            $html,
        );
    }

    private static function looksLikeHtml(string $input): bool
    {
        return (bool) preg_match('~^<(p|h[1-6]|ul|ol|blockquote|pre|div|img)[\s>]~i', $input);
    }

    /** Plain text → paragraphs: a blank line starts a new one, a line break stays, bare links become links. */
    public static function fromPlainText(string $text): string
    {
        $paragraphs = preg_split('/\R{2,}/u', str_replace("\r\n", "\n", $text)) ?: [];
        $out = '';
        foreach ($paragraphs as $paragraph) {
            $escaped = e(trim($paragraph));
            $escaped = (string) preg_replace_callback('~\bhttps?://[^\s<>"]{2,2000}~iu', function (array $m): string {
                $url = rtrim($m[0], '.,;:!?)');

                return '<a href="'.$url.'">'.$url.'</a>'.substr($m[0], strlen($url));
            }, $escaped);
            $out .= '<p>'.nl2br($escaped, false).'</p>';
        }

        return $out;
    }

    /** A link keeps its address, and how the writer wants it shown: one of the choices, or nothing (Embeds). */
    private static function choices(string $html): string
    {
        return ! str_contains($html, 'data-show') ? $html : (string) preg_replace_callback('~<a\b([^>]*)>~', function (array $m): string {
            preg_match('~ href="([^"]*)"~', $m[1], $href);
            $show = preg_match('~ data-show="('.implode('|', Embeds::CHOICES).')"~', $m[1], $s) ? ' data-show="'.$s[1].'"' : '';

            return isset($href[1]) ? '<a href="'.$href[1].'"'.$show.'>' : '<a>';
        }, $html);
    }

    public static function markOutsideLinks(string $html): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return (string) preg_replace_callback('~<a href="([^"]*)"~', function (array $m) use ($host): string {
            $linkHost = parse_url(html_entity_decode($m[1]), PHP_URL_HOST);
            $outside = is_string($linkHost) && $linkHost !== $host;

            return $outside ? '<a href="'.$m[1].'" rel="nofollow ugc noopener noreferrer" target="_blank"' : $m[0];
        }, $html);
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer !== null) {
            return self::$sanitizer;
        }

        return self::$sanitizer = self::cleaner(self::allowed()->allowElement('a', ['href', 'data-show']));
    }

    /** What cleans HTML by an allow-list, with a quick enough parser on every PHP. */
    public static function cleaner(HtmlSanitizerConfig $allowed): HtmlSanitizer
    {
        return new HtmlSanitizer($allowed, PHP_VERSION_ID < 80400 ? new ShallowParser : null);
    }

    /** The allow-list of a post. An article's (ArticleText) starts from it. */
    public static function allowed(): HtmlSanitizerConfig
    {
        return (new HtmlSanitizerConfig)
            ->allowElement('p')->allowElement('br')
            ->allowElement('strong')->allowElement('em')->allowElement('u')->allowElement('s')->allowElement('del')
            ->allowElement('h2')->allowElement('h3')
            ->allowElement('blockquote')->allowElement('ol')
            // Checklists and the marker: their attributes are checked again in checklists() and markers().
            ->allowElement('ul', ['data-type'])->allowElement('li', ['data-type', 'data-checked'])->allowElement('mark', ['data-color'])
            ->allowElement('code')->allowElement('pre')->allowElement('hr')
            ->allowElement('a', ['href'])
            // Pictures: only our own survive (ownPicturesOnly), with their size and words for screen readers.
            ->allowElement('img', ['src', 'alt', 'width', 'height'])
            ->allowRelativeMedias()
            // Pasted markup's equivalents keep their meaning.
            ->allowElement('b')->allowElement('i')
            // Everything else that carries words (pasted from a web page or a document) is unwrapped: the
            // tag goes, the text stays. Scripts, styles and frames are dropped with their content; pictures from elsewhere are dropped below.
            ->blockElement('div')->blockElement('span')->blockElement('section')->blockElement('article')
            ->blockElement('h1')->blockElement('h4')->blockElement('h5')->blockElement('h6')
            ->blockElement('table')->blockElement('thead')->blockElement('tbody')->blockElement('tr')->blockElement('td')->blockElement('th')
            ->blockElement('font')->blockElement('small')->blockElement('sup')->blockElement('sub')
            ->blockElement('label')->blockElement('figure')->blockElement('figcaption')
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks()
            ->withMaxInputLength(500_000);
    }
}
