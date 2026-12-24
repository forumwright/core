<?php

namespace Forumwright\Pages;

use Illuminate\Support\HtmlString;

/** What a block's view draws with: headings at the right level, buttons, pictures and icons. In the editor it also marks what can be typed into. */
final class Draw
{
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

        return new HtmlString("<{$h} class=\"".e($class).'" style="--n:'.self::longest($words).'"'.$this->ed($path, __('forumwright::pages.hint_heading')).'>'.nl2br(e($words), false)."</{$h}>");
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
        return new HtmlString($words === '' && ! $this->editing ? '' : '<p class="'.e($class).'"'.$this->ed($path, __('forumwright::pages.hint_line')).'>'.nl2br(e($words), false).'</p>');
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
