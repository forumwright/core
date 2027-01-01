<?php

namespace Forumwright\Pages;

use Illuminate\Support\HtmlString;

/** What a block's view draws with: headings at the right level, buttons, pictures and icons. In the editor it also marks what can be typed into. */
final class Draw
{
    private const GOLD = '/(?<!=)==(?=[^\s=])([^=]{1,20})(?<=\S)==(?!=)/u';

    public function __construct(
        public readonly string $id,
        private readonly Pictures $pictures,
        public readonly bool $editing = false,
        /** Its heading is the page's main one. */
        public readonly bool $main = false,
        /** It's the first block: its picture loads at once. */
        public readonly bool $first = false,
        /** Before every path: where a block inside another keeps its words. */
        private readonly string $in = '',
        /** A small line above its heading. */
        public readonly string $above = '',
    ) {}

    /** For a block inside this one. */
    public function in(string $path): self
    {
        return new self($this->id, $this->pictures, $this->editing, false, false, $this->in.$path.'.');
    }

    /** The attribute that lets the editor type here: 'heading', 'items.0.title'. Nothing outside the editor. */
    public function ed(string $path, string $hint = ''): HtmlString
    {
        return new HtmlString($this->editing ? ' data-f="'.e($this->in.$path).'"'.($hint !== '' ? ' data-hint="'.e($hint).'"' : '') : '');
    }

    /** Its heading: h1 when it opens the page, else h2. Nothing when it's empty (outside the editor). */
    public function heading(string $words, string $class = 'pb-h2', string $path = 'heading'): HtmlString
    {
        if ($words === '' && ! $this->editing) {
            return new HtmlString('');
        }
        $h = $this->main ? 'h1' : 'h2';
        $above = $path === 'heading' && $this->above !== '' ? '<p class="pb-above">'.e($this->above).'</p>' : '';

        return new HtmlString("{$above}<{$h} class=\"".e($class).'" style="--n:'.self::longest(self::plain($words)).'"'.$this->ed($path, __('forumwright::pages.hint_heading')).'>'.self::gold(nl2br(e($words), false))."</{$h}>");
    }

    /**
     * How wide the longest word is, in ordinary letters (an m counts for more than an i). The stylesheet makes a heading
     * no bigger than fits that word, so a narrow screen never breaks it in two. Scripts written without spaces break
     * anywhere, so there each letter is a word.
     */
    public static function longest(string $words): float
    {
        $most = 4.0;
        foreach (preg_split('/[\s\-]+|(?=[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}])/u', $words) ?: [] as $word) {
            $most = max($most, mb_strlen($word) + .6 * preg_match_all('/[mwMW@%]/', $word) + .2 * preg_match_all('/(?![MW])\p{Lu}/u', $word));
        }

        return round($most, 1);
    }

    public function line(string $words, string $class = 'pb-lead', string $path = 'line'): HtmlString
    {
        return new HtmlString($words === '' && ! $this->editing ? '' : '<p class="'.e($class).'"'.$this->ed($path, __('forumwright::pages.hint_line')).'>'.self::marked($words).'</p>');
    }

    /** ==New== in words that are escaped already: a small gold mark. The only one a heading has. */
    private static function gold(string $html): string
    {
        return preg_replace(self::GOLD, '<em class="pb-gold">$1</em>', $html) ?? $html;
    }

    /** A heading where only words can stand: the name of a switch, or for a screen reader. */
    public static function plain(string $words): string
    {
        return preg_replace(self::GOLD, '$1', $words) ?? $words;
    }

    /** Plain words with three small marks: **bold**, ==New== for a small gold mark, and [words](address) for a link. Everything else is only text. */
    public static function marked(string $words): HtmlString
    {
        $html = self::linked(nl2br(e($words), false));
        if (str_contains($html, '**') || str_contains($html, '==')) { // between tags only, so an address is never touched and no tag is cut in two
            $html = implode('', array_map(fn (string $s): string => str_starts_with($s, '<') ? $s : self::gold(preg_replace('/\*\*(?=\S)([^*]{1,200})(?<=\S)\*\*/u', '<b>$1</b>', $s) ?? $s), preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html]));
        }

        return new HtmlString($html);
    }

    /** [words](address) becomes a link, in words that are escaped already. An address that isn't allowed leaves only the words. */
    private static function linked(string $html): string
    {
        return ! str_contains($html, '](') ? $html : (string) preg_replace_callback('/\[([^\[\]]{1,160})\]\(([^()\s]{1,500})\)/', function (array $m): string {
            $href = Link::href(Link::clean(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5)));

            return $href === '' ? $m[1] : '<a href="'.e($href).'"'.(Link::outside($href) ? ' target="_blank" rel="noopener"' : '').'>'.$m[1].'</a>';
        }, $html);
    }

    /** @param array{label?: string, to?: string}|null $button */
    public function button(?array $button, string $class = 'pb-b1', string $path = 'button', string $icon = ''): HtmlString
    {
        $label = (string) ($button['label'] ?? '');
        if ($label === '' || (($button['to'] ?? '') === '' && ! $this->editing)) {
            return new HtmlString('');
        }
        $to = (string) ($button['to'] ?? '');
        $href = Link::href($to);
        // Members don't need "Join": it's hidden for them (by CSS, since they share this drawing with visitors).
        $guests = in_array($to, ['join', 'signin'], true) ? ' pb-guests' : '';

        return new HtmlString('<a class="pb-b '.e($class).$guests.'" href="'.e($href === '' ? '#' : $href).'"'.(Link::outside($href) ? ' target="_blank" rel="noopener"' : '').'>'
            .($icon !== '' ? Icons::svg($icon, 19) : '').'<span'.$this->ed($path.'.label').'>'.e($label).'</span></a>');
    }

    /** A list, one on each line: ticked, or with a dash where a line starts with "- ". A line that's all **bold** is a small heading in it. */
    public function points(string $lines): HtmlString
    {
        $html = '';
        foreach (array_filter(array_map('trim', explode("\n", $lines)), fn (string $l): bool => $l !== '') as $line) {
            $not = preg_match('/^[-–—]\s+/u', $line) === 1;
            $words = self::marked($not ? (string) preg_replace('/^[-–—]\s+/u', '', $line) : $line);
            $html .= preg_match('/^\*\*[^*]+\*\*$/', $line) === 1 ? '<li class="is-head"><span>'.$words.'</span></li>'
                : '<li'.($not ? ' class="is-not"' : '').'><span>'.($not ? '<i aria-hidden="true"></i>' : Icons::svg('check', 18, 2.4)).'</span><span>'.$words.'</span></li>';
        }

        return new HtmlString($html === '' ? '' : '<ul class="pb-points is-plain pb-list">'.$html.'</ul>');
    }

    /** @param array<string, mixed>|null $picture */
    public function img(?array $picture, string $sizes = '100vw', bool $first = false): HtmlString
    {
        return $this->pictures->img($picture, $sizes, $first || $this->first);
    }

    public function icon(string $name, int $size = 20, float $weight = 2): HtmlString
    {
        return new HtmlString(Icons::svg($name, $size, $weight));
    }
}
