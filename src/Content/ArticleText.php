<?php

namespace Forumwright\Content;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use LengthException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;

/**
 * The text of a knowledge base article: what a post may have (RichText), plus what instructions need: numbered steps,
 * notes, warnings and tables. Cleaned on the way in and stored clean, like posts. Posts never get these.
 *
 *   steps      <ol data-type="steps"><li><h3>Open your backups</h3><p>…</p></li></ol>
 *   a note     <aside data-type="note">…</aside>, a warning has data-type="warning"
 *   a table    <table> with <th> for the names; cells next to each other can be joined
 *   a picture  can have a second one for dark pages: <img src="/i/…" data-dark="/i/…" data-dark-size="800x600">
 *   code       <pre><code class="language-php">, always plain: CodeColors makes the colored copy
 */
final class ArticleText
{
    public const NOTES = ['note', 'warning'];

    /** Characters, markup included. */
    public const MAX = 200_000;

    private const MAX_SPAN = 20;

    private static ?HtmlSanitizer $sanitizer = null;

    /** Clean HTML from the editor, an import or a paste; or plain text from a browser without JavaScript. */
    public static function clean(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }
        if (mb_strlen($input) > self::MAX) {
            throw new LengthException('An article this long is refused, never cut.');
        }
        $html = preg_match('~^<(p|h[1-6]|ul|ol|blockquote|pre|div|img|table|aside|hr)[\s>]~i', $input)
            ? self::sanitizer()->sanitize(self::normalise($input))
            : RichText::fromPlainText($input);
        $html = RichText::ownPicturesOnly(RichText::markOutsideLinks(self::tables(self::blocks(RichText::checklists($html)))), dark: true);

        // The empty lines the editor leaves at the end of a step, a note or the whole text.
        $html = (string) preg_replace('~(?<=</p>|</h2>|</h3>|</ul>|</ol>|</pre>|</aside>|</table>|</blockquote>)(?:<p></p>)+(?=</li>|</aside>|\s*$)~', '', $html);

        return self::plain($html) === '' && ! str_contains($html, '<img') ? '' : trim($html);
    }

    /**
     * Stored article text, ready to print: every heading gets its address, and a wide table scrolls on its own.
     *
     * @param  string|null  $scheme  what the site is set to: light, dark, or null when it follows the reader's device
     */
    public static function render(string $html, ?string $scheme = null): HtmlString
    {
        $html = self::pictures($html, $scheme);
        $html = self::eachHeading($html, fn (array $h): string => '<h'.$h['level'].' id="'.$h['id'].'">'.$h['html'].'</h'.$h['level'].'>');
        $html = str_replace(['<table>', '</table>'], ['<div class="fw-table" tabindex="0" role="region" aria-label="'.e(__('forumwright::knowledge.table')).'"><table>', '</table></div>'], $html);
        foreach (self::NOTES as $type) {
            $html = str_replace('<aside data-type="'.$type.'">', '<aside data-type="'.$type.'" role="note" aria-label="'.e(__('forumwright::knowledge.'.$type)).'">', $html);
        }

        return RichText::render($html);
    }

    /**
     * A picture with a second one for dark pages. A site that is always light or dark gets the one it needs. Otherwise the
     * browser picks, before it downloads anything: a reader never gets both, and each keeps its own size.
     */
    private static function pictures(string $html, ?string $scheme): string
    {
        return (string) preg_replace_callback('~<img src="([^"]*)" data-dark="([^"]*)" data-dark-size="(\d+)x(\d+)"([^>]*)>~', function (array $m) use ($scheme): string {
            $light = '<img src="'.$m[1].'"'.$m[5].'>';

            return match ($scheme) {
                'light' => $light,
                'dark' => '<img src="'.$m[2].'"'.preg_replace('~ (?:width|height)="\d+"~', '', $m[5]).' width="'.$m[3].'" height="'.$m[4].'">',
                default => '<picture><source media="(prefers-color-scheme: dark)" srcset="'.$m[2].'" width="'.$m[3].'" height="'.$m[4].'">'.$light.'</picture>',
            };
        }, $html);
    }

    /**
     * What is on the page, in order, for "On this page" and for links to one step.
     *
     * @return list<array{id: string, level: int, text: string}>
     */
    public static function outline(string $html): array
    {
        $outline = [];
        self::eachHeading($html, function (array $h) use (&$outline): string {
            $outline[] = ['id' => $h['id'], 'level' => $h['level'], 'text' => $h['text']];

            return '';
        });

        return $outline;
    }

    /**
     * The text cut at its headings, in plain words: each piece with the address of its own heading. What comes before the
     * first one has none.
     *
     * @return list<array{id: string|null, level: int, heading: string, text: string}>
     */
    public static function parts(string $html): array
    {
        $marks = [];
        $cut = "\u{1D}";
        $html = self::eachHeading(str_replace($cut, '', $html), function (array $h) use (&$marks, $cut): string {
            $marks[] = ['id' => $h['id'], 'level' => $h['level'], 'heading' => $h['text']];

            return $cut;
        });
        $parts = [];
        foreach (explode($cut, $html) as $i => $piece) {
            // Numbers and bullets are part of what instructions say.
            $text = self::plain((string) preg_replace('~<li>~', '<li>- ', $piece));
            $parts[] = ($marks[$i - 1] ?? ['id' => null, 'level' => 0, 'heading' => '']) + ['text' => $text];
        }

        return $parts[0]['text'] === '' && count($parts) > 1 ? array_slice($parts, 1) : $parts;
    }

    /** The words without markup. Cells and notes keep a space between them. */
    public static function plain(string $html): string
    {
        return RichText::plain((string) preg_replace('~</(td|th|aside)>~', ' ', $html));
    }

    /**
     * A heading's address is its words ("s-open-your-backups"), so it stays the same when text around it changes. The
     * second one with the same words gets a number. A heading that is only a picture stays as it is, without one.
     *
     * @param  callable(array{id: string, level: int, text: string, html: string}): string  $do
     */
    private static function eachHeading(string $html, callable $do): string
    {
        $used = [];

        return (string) preg_replace_callback('~<h([23])>(.*?)</h\1>~s', function (array $m) use ($do, &$used): string {
            $text = RichText::plain($m[2]);
            if ($text === '') {
                return str_contains($m[2], '<img') ? $m[0] : '';
            }
            $base = 's-'.(rtrim(Str::limit(Str::slug($text), 60, ''), '-') ?: 'part');
            for ($id = $base, $n = 2; isset($used[$id]); $n++) {
                $id = $base.'-'.$n;
            }
            $used[$id] = true;

            return $do(['id' => $id, 'level' => (int) $m[1], 'text' => $text, 'html' => $m[2]]);
        }, $html);
    }

    /** Steps, notes and code keep only their own attribute, with a value we know. */
    private static function blocks(string $html): string
    {
        return (string) preg_replace_callback('~<(ol|aside)\b[^>]*>~', fn (array $m): string => match (true) {
            $m[1] === 'aside' => '<aside data-type="'.(str_contains($m[0], ' data-type="warning"') ? 'warning' : 'note').'">',
            str_contains($m[0], ' data-type="steps"') => '<ol data-type="steps">',
            default => '<ol>',
        }, (string) preg_replace_callback('~(<pre>)?<code\b([^>]*)>~', function (array $m): string {
            $language = $m[1] !== '' && preg_match('~\sclass="(?:[^"]*\s)?language-([\w-]+)~', $m[2], $l) ? CodeColors::language($l[1]) : null;

            return $m[1].'<code'.($language === null ? '' : ' class="language-'.$language.'"').'>';
        }, $html));
    }

    /**
     * A name cell says what it names: its column when the whole row is names, otherwise its row. Joined cells keep a
     * sensible number, and nothing else stays on a cell.
     */
    private static function tables(string $html): string
    {
        if (! str_contains($html, '<table')) {
            return $html;
        }

        return (string) preg_replace_callback('~<tr>(.*?)</tr>~s', function (array $row): string {
            $scope = str_contains($row[1], '<td') ? 'row' : 'col';

            return '<tr>'.preg_replace_callback('~<(td|th)\b([^>]*)>~', function (array $m) use ($scope): string {
                $spans = '';
                foreach (['colspan', 'rowspan'] as $name) {
                    if (preg_match('~\s'.$name.'="(\d{1,3})"~', $m[2], $n) && (int) $n[1] > 1) {
                        $spans .= ' '.$name.'="'.min((int) $n[1], self::MAX_SPAN).'"';
                    }
                }

                return '<'.$m[1].($m[1] === 'th' ? ' scope="'.$scope.'"' : '').$spans.'>';
            }, $row[1]).'</tr>';
        }, $html);
    }

    /**
     * Pasted markup mapped onto what an article has: the title is the page's only h1, a table's caption is a line above
     * it, and its last rows are rows like the others.
     */
    private static function normalise(string $html): string
    {
        return (string) preg_replace(
            ['~<(/?)h1\b~i', '~<(/?)h[4-6]\b~i', '~<(/?)div\b~i', '~<(/?)tfoot\b~i', '~(<table\b[^>]*>)\s*<caption\b[^>]*>(.*?)</caption>~is'],
            ['<$1h2', '<$1h3', '<$1p', '<$1tbody', '<p>$2</p>$1'],
            $html,
        );
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= RichText::cleaner(RichText::allowed()
            ->allowElement('ol', ['data-type'])->allowElement('aside', ['data-type'])->allowElement('code', ['class'])
            ->allowElement('img', ['src', 'alt', 'width', 'height', 'data-dark', 'data-dark-size'])
            ->allowElement('table')->allowElement('thead')->allowElement('tbody')->allowElement('tr')
            ->allowElement('td', ['colspan', 'rowspan'])->allowElement('th', ['colspan', 'rowspan'])
            // The marker belongs to posts: the words stay.
            ->blockElement('mark')
            // Counted in bytes, up to four for one character.
            ->withMaxInputLength(self::MAX * 4));
    }
}
