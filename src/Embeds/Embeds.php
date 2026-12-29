<?php

namespace Forumwright\Embeds;

use Forumwright\Content\RichText;
use Forumwright\Door\Door;
use Forumwright\Links\LinkPreviews;
use Forumwright\Messaging\MessageFormatter;
use Forumwright\Models\Message;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Links that open up: in the post where they stand, not at its end. The post itself keeps the plain link (and one word if the
 * writer chose "small" or "just a link"), so exports, emails, search and other networks never notice.
 *
 * - An address alone on its line becomes the embed.
 * - Any other link stays a link. If nothing in the post opened up by itself, the first one that has something to show opens
 *   below its paragraph.
 * - At most five, and after two large ones the next are small. In a feed: only the first, and small.
 */
final class Embeds
{
    public const MOST = 5;

    public const LARGE = 2;

    /** An article may lead to more places than a post. */
    public const MOST_IN_PAGE = 20;

    /** What a writer can choose for a link (data-show on it). Nothing chosen: as large as there's room for. */
    public const CHOICES = ['large', 'small', 'link'];

    /** @var array<string, array{0: string, 1: array<string, mixed>}|null> our own places on this page, by kind and key; null: not for this reader */
    private array $places = [];

    /** Whether pages on other sites may open in the post being drawn, and whether they're looked at when nobody has yet. */
    private bool $outside = true;

    private bool $looks = false;

    /** @var array<string, array{0: string, 1: string}|null> address => the place it leads to */
    private array $found = [];

    private readonly Places $kinds;

    /** @var array<int, int|null> trust levels of writers whose level didn't come with their post */
    private array $trust = [];

    public function __construct(private readonly LinkPreviews $previews, Places $kinds, private readonly Settings $settings)
    {
        $this->kinds = $kinds->fresh();
    }

    /**
     * Before a page of posts is shown: one look at what's stored about other sites, and one per kind of our own places,
     * however many links there are.
     *
     * @param  iterable<mixed>  $bodies
     */
    public function prime(iterable $bodies): void
    {
        if (! $this->on()) {
            return;
        }
        $urls = [];
        foreach ($bodies as $body) {
            foreach (is_string($body) && str_contains($body, '<a ') ? self::links($body) : [] as $link) {
                $urls[$link['url']] = true;
            }
        }
        $this->know(array_map(strval(...), array_keys($urls)));
    }

    /** @param list<string> $urls */
    private function know(array $urls): void
    {
        $outside = $ask = [];
        foreach ($urls as $url) {
            $place = $this->place($url);
            if ($place === null) {
                $outside[] = $url;
            } elseif (! array_key_exists(implode(' ', $place), $this->places)) {
                $ask[$place[0]][$place[1]] = $place[1];
                $this->places[implode(' ', $place)] = null;
            }
        }
        $this->previews->prime($outside);
        if (app(Door::class)->outside()) {
            return; // one of the few pages strangers see of a closed community: links to anything inside stay links, whoever makes the cards
        }
        $reader = auth()->user();
        foreach ($ask as $kind => $keys) {
            foreach ($this->kinds->open($kind, array_values($keys), $reader instanceof User ? $reader : null) as $key => $card) {
                $this->places[$kind.' '.$key] = $card;
            }
        }
    }

    /**
     * While somebody writes: the same rules as for the finished post. Each link's card, or why it has none.
     *
     * @param  list<array{url: string, show: ?string, alone: bool, quiet: bool}>  $links  in the order they're written
     * @param  bool  $page  an article or a lesson: only what stands alone opens
     * @return array<int, array{state: string, html?: string, small?: bool}> card, none, next, later; not in it: nothing to say
     */
    public function whileWriting(array $links, User $writer, bool $page = false): array
    {
        if (! $this->on()) {
            return [];
        }
        $this->outside = $this->trusts($writer->trust_level);
        $links = $page ? array_map(fn (array $l): array => ['quiet' => $l['quiet'] || ! $l['alone']] + $l, $links) : $links;
        $most = $page ? self::MOST_IN_PAGE : self::MOST;
        $may = array_filter($links, fn (array $l): bool => $l['show'] !== 'link' && ! $l['quiet']);
        $alone = array_filter($may, fn (array $l): bool => $l['alone']);
        $asked = array_slice(array_values(array_unique(array_column($alone ?: $may, 'url'))), 0, $most);
        $states = ! $this->outside ? [] : $this->previews->lookNow(array_values(array_filter($asked, fn (string $url): bool => $this->place($url) === null)), $writer->id);
        $this->know(array_column($may, 'url'));
        $out = [];
        foreach ($this->choose($links, $most, self::LARGE) as $i => $card) {
            $out[$i] = ['state' => 'card'] + $card;
        }
        foreach (array_diff_key($may, $out) as $i => $link) {
            $state = $states[$link['url']] ?? null;
            if ($state === 'next' || ($link['alone'] && $state !== null && $state !== 'ready')) {
                $out[$i] = ['state' => $state];
            }
        }
        ksort($out);

        return $out;
    }

    /** @return array{0: string, 1: string}|null */
    private function place(string $url): ?array
    {
        if (! array_key_exists($url, $this->found)) {
            $this->found[$url] = $this->kinds->find($url);
        }

        return $this->found[$url];
    }

    /** The owner's switch: without it every link stays a link. */
    public function on(): bool
    {
        return (bool) $this->settings->get('embeds.on', true);
    }

    /** Whether pages this post links to are fetched and shown. New members' links stay links, unless the owner says otherwise. */
    public function trustsWriterOf(Post|Reply|Message $post): bool
    {
        if (! $this->on() || $post->user_id === null) {
            return $this->on();
        }
        $author = $post->relationLoaded('author') ? $post->author : null;
        if ($author !== null && array_key_exists('trust_level', $author->getAttributes())) {
            return $this->trusts($author->trust_level);
        }
        if (! array_key_exists($post->user_id, $this->trust)) {
            $level = User::query()->whereKey($post->user_id)->value('trust_level');
            $this->trust[$post->user_id] = $level === null ? null : (int) $level;
        }

        return $this->trusts($this->trust[$post->user_id] ?? 0);
    }

    private function trusts(int $level): bool
    {
        return $level > 0 || (bool) $this->settings->get('embeds.new', false);
    }

    /**
     * What a moderator may switch off in this post: the sites whose cards are in it.
     *
     * @return list<string>
     */
    public function sites(Post|Reply $post): array
    {
        if (! str_contains($post->body, '<a ') || ! $this->trustsWriterOf($post)) {
            return [];
        }
        $this->prime([$post->body]);
        $hosts = [];
        foreach (self::links($post->body) as $link) {
            if ($this->place($link['url']) === null && $this->previews->ready($link['url']) !== null) {
                $hosts[LinkPreviews::host($link['url'])] = true;
            }
        }

        return array_slice(array_map(strval(...), array_keys($hosts)), 0, self::MOST);
    }

    /** Which pages may open in what's drawn now: those of a writer the site trusts, looked at anew only when the post is public. */
    private function writtenBy(Post|Reply|Message|null $by): void
    {
        $this->outside = $by === null || $this->trustsWriterOf($by);
        $this->looks = $by !== null && ($by instanceof Message ? $by->deleted_at : $by->hidden_at) === null;
    }

    /** A stored body, ready to print, with its embeds in place. */
    public function body(string $html, bool $feed = false, Post|Reply|null $by = null): HtmlString
    {
        $html = RichText::render($html)->toHtml();
        if (! str_contains($html, '<a ') || ! $this->on()) {
            return new HtmlString($html);
        }
        $this->writtenBy($by);
        $this->prime([$html]);

        return new HtmlString($this->drawn(self::blocks($html), $feed ? 1 : self::MOST, $feed ? -1 : self::LARGE));
    }

    /**
     * An article or a lesson, ready to print. Here a page opens only where its address stands alone on a line, also inside a
     * step or a note: a link in a sentence of instructions stays a link, and old articles don't suddenly look different.
     *
     * @param  bool  $public  whether it's published: only then are pages looked at that nobody has looked at yet
     */
    public function page(HtmlString|string $html, bool $public): HtmlString
    {
        $html = (string) $html;
        $blocks = str_contains($html, '<a ') && $this->on()
            ? preg_split('~(<blockquote>.*?</blockquote>|<pre.*?</pre>|<table.*?</table>|<p>.*?</p>)~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) : false;
        if ($blocks === false) {
            return new HtmlString($html);
        }
        $this->writtenBy(null);
        $this->looks = $public;
        $this->prime([$html]);

        return new HtmlString($this->drawn($blocks, self::MOST_IN_PAGE, self::LARGE, onlyAlone: true));
    }

    /** @param Collection<int, Message> $messages */
    public function primeMessages(Collection $messages): void
    {
        $this->prime($messages->whereNull('deleted_at')->map(fn (Message $m): string => MessageFormatter::toHtml($m->body)->toHtml()));
    }

    /**
     * One card, small, below a private message: the first of its links that has something to show. For whoever is reading, so
     * only after they've taken the conversation.
     */
    public function message(Message $message): HtmlString
    {
        $html = $this->on() && $message->deleted_at === null && MessageFormatter::hasLink($message->body) ? MessageFormatter::toHtml($message->body)->toHtml() : '';
        if ($html === '') {
            return new HtmlString('');
        }
        $this->writtenBy($message);
        $this->prime([$html]);
        $links = array_map(fn (array $link): array => $link + ['alone' => false, 'quiet' => LinkPreviews::personal($link['url'])], self::links($html));

        return new HtmlString(implode('', array_column($this->choose($links, 1, -1), 'html')));
    }

    /**
     * For an email: the first page on another site that a post shows. Never a place of our own, whoever gets the mail: in a job
     * nobody is reading, so nobody can be asked whether they may open it. Those stay links.
     *
     * @return array{title: string, name: ?string, host: string, url: string}|null
     */
    public function forMail(Post|Reply $post): ?array
    {
        if (! str_contains($post->body, '<a ') || ! $this->trustsWriterOf($post)) {
            return null;
        }
        $urls = [];
        foreach (self::blocks($post->body) as $block) {
            foreach (self::quiet($block) ? [] : self::links($block) as $link) {
                if ($link['show'] !== 'link' && $this->place($link['url']) === null) {
                    $urls[] = $link['url'];
                }
            }
        }
        $this->previews->prime($urls);
        foreach ($urls as $url) {
            if (($page = $this->previews->ready($url)) !== null) {
                return ['title' => (string) $page->title, 'url' => (string) $page->url] + LinkPreviews::from($page);
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $blocks
     * @param  bool  $onlyAlone  no card for a link inside a sentence
     */
    private function drawn(array $blocks, int $left, int $large, bool $onlyAlone = false): string
    {
        $links = $lines = [];
        foreach ($blocks as $i => $block) {
            $lines[$i] = str_starts_with($block, '<p>') ? self::lines($block) : null;
            foreach ($lines[$i] ?? ($onlyAlone ? [] : [$block]) as $j => $line) {
                foreach (is_array($line) ? [$line] : ($onlyAlone ? [] : self::links($line)) as $link) {
                    $links[] = $link + ['alone' => is_array($line), 'quiet' => self::quiet($block), 'at' => [$i, is_array($line) ? $j : null]];
                }
            }
        }
        $instead = $below = [];
        foreach ($this->choose($links, $left, $large) as $n => $card) {
            [$i, $j] = $links[$n]['at'];
            $j === null ? $below[$i] = $card['html'] : $instead[$i][$j] = $card['html'];
        }
        $out = '';
        foreach ($blocks as $i => $block) {
            $apart = isset($instead[$i]) ? $lines[$i] ?? [] : [];
            foreach ($apart as $j => $line) {
                // The words of a post are counted (highlights, reactions to words): what the embed replaced stays there, unseen.
                $card = $instead[$i][$j] ?? null;
                $out .= ($card === null ? '<p>' : '<p hidden>').(is_array($line) ? $line['html'] : $line).'</p>'.$card;
            }
            $out .= ($apart === [] ? $block : '').($below[$i] ?? '');
        }

        return $out;
    }

    /** Only the card, small: for a feed that shows a few words of a post and not its body. */
    public function first(string $html, Post|Reply|null $by = null): HtmlString
    {
        if (! str_contains($html, '<a ') || ! $this->on()) {
            return new HtmlString('');
        }
        $this->writtenBy($by);
        $this->prime([$html]);
        $links = [];
        foreach (self::blocks($html) as $block) {
            foreach (self::links($block) as $link) {
                $links[] = $link + ['alone' => false, 'quiet' => self::quiet($block)];
            }
        }

        return new HtmlString(implode('', array_column($this->choose($links, 1, -1), 'html')));
    }

    /** What somebody quotes, and code, stays as it is. */
    private static function quiet(string $block): bool
    {
        return (bool) preg_match('~^<(?:blockquote|pre)~', $block);
    }

    /**
     * The rules: which links open up, and how large. Whoever stands alone on a line, up to five; without any, the first one that
     * has something to show.
     *
     * @param  list<array{url: string, show: ?string, alone: bool, quiet: bool, ...}>  $links
     * @param  int  $large  how many may be large; -1: none, whatever the writer chose
     * @return array<int, array{html: string, small: bool}>
     */
    private function choose(array $links, int $left, int $large): array
    {
        $out = [];
        foreach ($links as $i => $link) {
            if ($link['alone'] && count($out) < $left && ($card = $this->card($link, $large)) !== null) {
                $out[$i] = $card;
            }
        }
        foreach ($out === [] ? $links : [] as $i => $link) {
            if (! $link['quiet'] && ($card = $this->card($link, $large)) !== null) {
                return [$i => $card];
            }
        }

        return $out;
    }

    /**
     * The embed of one link, or null when it stays a link. Takes one from the large ones that are left.
     *
     * @param  array{url: string, show: ?string, ...}  $link
     * @return array{html: string, small: bool}|null
     */
    private function card(array $link, int &$large): ?array
    {
        if ($link['show'] === 'link') {
            return null;
        }
        $small = $link['show'] === 'small' || $large < 0 || ($large === 0 && $link['show'] !== 'large');
        if (($place = $this->place($link['url'])) !== null) {
            $card = $this->places[implode(' ', $place)] ?? null;
            $html = $card === null || ! $this->kinds->has($place[0]) ? null : $this->draw($card[0], $card[1] + ['url' => $link['url'], 'small' => $small], $place[0]);
        } else {
            $page = $this->outside ? $this->previews->ready($link['url']) : null;
            if ($page === null && $this->outside && $this->looks) {
                $this->previews->neverSeen($link['url']);
            }
            $html = $page === null ? null : $this->draw('forumwright::embeds.page', ['page' => $page, 'small' => $small]);
        }
        if ($html === null) {
            return null;
        }
        $large = $small ? $large : max(0, $large - 1);

        return ['html' => $html, 'small' => $small];
    }

    /**
     * A card that fails is a link that stays a link, and so are the others of its kind on this page.
     *
     * @param  array<string, mixed>  $with
     */
    private function draw(string $view, array $with, ?string $kind = null): ?string
    {
        try {
            return trim(view($view, $with)->render());
        } catch (Throwable $e) {
            $kind === null ? report($e) : $this->kinds->leaveOut($kind, $e);

            return null;
        }
    }

    /**
     * The parts of a body that stand below each other: its paragraphs, lists, headings. Cleaned HTML only, where every
     * tag is closed.
     *
     * @return list<string>
     */
    public static function blocks(string $html): array
    {
        preg_match_all('~<(/?)([a-z][a-z0-9]*)\b[^>]*>~i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $blocks = [];
        $from = $depth = 0;
        foreach ($tags as $tag) {
            $end = $tag[0][1] + strlen($tag[0][0]);
            if (! in_array(strtolower($tag[2][0]), ['br', 'hr', 'img'], true)) {
                $depth += $tag[1][0] === '/' ? -1 : 1;
            } elseif ($depth > 0 || strtolower($tag[2][0]) !== 'hr') {
                continue;
            }
            if ($depth === 0) {
                $blocks[] = substr($html, $from, $end - $from);
                $from = $end;
            }
        }
        if ($from < strlen($html)) {
            $blocks[] = substr($html, $from);
        }

        return $blocks;
    }

    /**
     * A paragraph taken apart where an address stands alone on a line: words as they are, addresses as links. Null when
     * there's none, so the paragraph stays as it is.
     *
     * @return list<string|array{url: string, show: ?string, html: string}>|null
     */
    private static function lines(string $paragraph): ?array
    {
        $out = [];
        $words = [];
        $found = false;
        $flush = function () use (&$out, &$words): void {
            if (trim(implode('', $words)) !== '') {
                $out[] = implode('<br>', $words);
            }
            $words = [];
        };
        foreach (preg_split('~<br\s*/?>~', substr($paragraph, 3, -4)) ?: [] as $line) {
            if (! self::closed($line)) {
                return null; // bold or marked over several lines: taken apart, the rest would lose it
            }
            $links = preg_match('~^\s*<a [^>]*>[^<]*</a>\s*$~', $line) ? self::links($line) : [];
            if ($links !== [] && self::saysItsAddress($line, $links[0]['url'])) {
                $flush();
                $out[] = ['html' => trim($line)] + $links[0];
                $found = true;
            } else {
                $words[] = $line;
            }
        }
        $flush();

        return $found ? $out : null;
    }

    /** Whether every tag that opens in a line closes in it, too. */
    private static function closed(string $line): bool
    {
        $open = [];
        preg_match_all('~<(/?)([a-z][a-z0-9]*)\b[^>]*>~i', $line, $tags, PREG_SET_ORDER);
        foreach ($tags as [, $end, $tag]) {
            if ($tag === 'img') {
                continue;
            }
            if ($end === '') {
                $open[] = $tag;
            } elseif (array_pop($open) !== $tag) {
                return false;
            }
        }

        return $open === [];
    }

    /** Whether the link's words are only its address, however it's shortened. Words of the writer's own stay where they are. */
    private static function saysItsAddress(string $link, string $url): bool
    {
        $bare = fn (string $s): string => rtrim((string) preg_replace('~^(?:https?://)?(?:www\.)?~i', '', trim($s)), '/');
        $said = $bare(html_entity_decode(strip_tags($link), ENT_QUOTES | ENT_HTML5));

        return $said !== '' && strcasecmp($said, $bare($url)) === 0;
    }

    /** @return list<array{url: string, show: ?string, html: string}> the links in a piece of a body, in order; somebody's @name isn't one */
    private static function links(string $html): array
    {
        preg_match_all('~<a href="((?:https?:/)?/(?!(?:@|&\#64;)\w+">(?:@|&\#64;))[^"]+)"([^>]*)>.*?</a>~is', $html, $found, PREG_SET_ORDER);

        return array_map(fn (array $m): array => [
            'url' => html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5),
            'show' => preg_match('~ data-show="('.implode('|', self::CHOICES).')"~', $m[2], $show) ? $show[1] : null,
            'html' => $m[0],
        ], $found);
    }
}
