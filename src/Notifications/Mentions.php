<?php

namespace Forumwright\Notifications;

use DOMDocument;
use DOMText;
use DOMXPath;
use Forumwright\Members\Handle;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Support\SiteAddress;

/**
 * @mentions. A mention picked in the editor is saved as a link to the profile (<a href="/@handle">@handle</a>);
 * one typed by hand is turned into the same link, but only for members who exist (in one query). Mentioned
 * members are told, once each, at most MAX per post; the Notifier still applies blocks, access and preferences.
 */
final class Mentions
{
    public const MAX = 10;

    private const HANDLE = '[A-Za-z0-9_]{1,30}';

    public function __construct(private readonly Notifier $notifier) {}

    /** Links typed @handles of real members (never inside links or code). Cleaned HTML in, cleaned HTML out. */
    public function link(string $html): string
    {
        // The sanitizer writes @ as &#64;: read the text as a browser would.
        // A tag ends a word: without the space, "@ben</p><p>Next" reads "@benNext", and nobody is called that.
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (! str_contains($text, '@')) {
            return $html;
        }
        $typed = self::typed();
        preg_match_all($typed, $text, $m);
        $wanted = array_values(array_unique(array_map(fn ($h) => Handle::normalize(substr($h, 1)), $m[1])));
        if ($wanted === []) {
            return $html;
        }
        // Only where the link leads to a profile that opens: not for somebody erased, suspended, waiting, or whose address was never confirmed.
        $real = User::query()->whereIn('handle', array_slice($wanted, 0, 50))->active()->arrived()->pluck('handle')->all();
        if ($real === []) {
            return $html;
        }
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="fw-m">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xpath = new DOMXPath($doc);
        $nodes = $xpath->query('//div[@id="fw-m"]//text()[not(ancestor::a) and not(ancestor::code) and not(ancestor::pre)]');
        foreach ($nodes === false ? [] : iterator_to_array($nodes) as $node) {
            if (! $node instanceof DOMText || ! str_contains($node->data, '@')) {
                continue;
            }
            $parts = preg_split($typed, $node->data, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
            if (count($parts) < 2) {
                continue;
            }
            $frag = $doc->createDocumentFragment();
            foreach ($parts as $part) {
                $handle = str_starts_with($part, '@') ? Handle::normalize(substr($part, 1)) : null;
                if ($handle !== null && in_array($handle, $real, true)) {
                    $a = $doc->createElement('a', '@'.$handle);
                    $a->setAttribute('href', '/@'.$handle);
                    $frag->appendChild($a);
                } elseif ($part !== '') {
                    $frag->appendChild($doc->createTextNode($part));
                }
            }
            $node->parentNode?->replaceChild($frag, $node);
        }
        $root = $doc->getElementById('fw-m');
        $out = '';
        foreach ($root === null ? [] : iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    /**
     * Not the names in a quote: those stay links, but whoever wrote the words told them already.
     *
     * Nor a profile on another site: youtube.com/@sam isn't our Sam.
     *
     * @return list<string> the handles a body mentions (links to /@handle), in order, once each
     */
    public function handles(string $html): array
    {
        preg_match_all('~href="(https?://[^"/]+)?/(?:@|&#64;)('.self::HANDLE.')"~', self::unquoted($html), $m, PREG_SET_ORDER);
        $ours = array_filter($m, fn (array $link): bool => $link[1] === '' || SiteAddress::isOwn(html_entity_decode($link[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return array_values(array_unique(array_map(fn (array $link) => Handle::normalize($link[2]), $ours)));
    }

    /** "@sam" as somebody types it. Not the start of "@sam@elsewhere.example", an account on another server; with our own address behind it, it's ours. */
    private static function typed(): string
    {
        $here = preg_quote((string) parse_url(SiteAddress::root(), PHP_URL_HOST), '~');

        return '~(?<![\w/@])(@'.self::HANDLE.'+)(?!@(?!'.$here.'(?![\w.-]*\w))\w)~ui';
    }

    /**
     * Tells the members a new post or reply mentions. $skip: people already told about this by another
     * notification (the post's author, who gets "replied"), so nobody hears it twice.
     *
     * @param  list<int>  $skip
     */
    public function notify(string $html, User $author, Post $post, ?int $replyId = null, array $skip = []): void
    {
        $handles = array_slice($this->handles($html), 0, self::MAX);
        if ($handles === []) {
            return;
        }
        foreach (User::query()->whereIn('handle', $handles)->get() as $user) {
            if (! in_array($user->id, $skip, true)) {
                $this->notifier->notify($user, 'mention', $author, $post, $replyId);
            }
        }
    }

    /** A body without its quotes, quotes in quotes included. */
    private static function unquoted(string $html): string
    {
        $out = '';
        $depth = 0;
        foreach (preg_split('~(</?blockquote\b[^>]*>)~i', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $piece) {
            if ($i % 2 === 1) {
                $depth = max(0, $depth + (str_starts_with($piece, '</') ? -1 : 1));
            } elseif ($depth === 0) {
                $out .= $piece;
            }
        }

        return $out;
    }
}
