<?php

namespace Forumwright\Helper;

use Forumwright\Content\ArticleText;
use Forumwright\Forum\PostAccess;
use Forumwright\Knowledge\Articles;
use Forumwright\Models\KbArticle;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Search\AnyWord;
use Forumwright\Search\Search;
use Illuminate\Database\Eloquent\Builder;

/**
 * The pieces of guides (and of discussions) that fit a question best. It asks no AI: words and a reader go
 * in, passages come out, and everything in them is something that reader may open right now.
 */
final class Finder
{
    /** Characters in one passage: about 650 tokens. */
    private const LONG = 2600;

    private const CANDIDATES = 40;

    /** From one article, so one long guide doesn't push the others out. */
    private const EACH = 2;

    /** Discussions read for one question. */
    private const THREADS = 3;

    public function __construct(private readonly Search $search, private readonly Articles $articles, private readonly PostAccess $access, private readonly Setup $setup) {}

    /**
     * @param  list<int>  $without  sections to leave out: whoever asks has to say so, also when there are none
     * @return list<Passage> best first
     */
    public function guides(string $words, ?User $reader, array $without, int $most = 6): array
    {
        $terms = array_map(AnyWord::cut(...), AnyWord::terms($words));
        $this->search->anyOf($words, $reader, 0, self::CANDIDATES, array_map(fn (int $id): string => 'k'.$id, $without));
        $pieces = [];
        // Asked again here, whatever the search said.
        foreach ($this->articles->readable($reader)->whereIn('id', $this->search->articles ?: [0])->when($without !== [], fn (Builder $q) => $q->whereNotIn('section_id', $without))->get(['id', 'title', 'summary', 'body']) as $article) {
            $url = $article->url();
            foreach (self::pieces($article) as $parts) {
                $pieces[] = new Passage(Passage::ARTICLE, $article->id, $article->title, array_map(fn (array $p): array => ['url' => $url.($p['id'] === null ? '' : '#'.$p['id']), 'heading' => $p['heading'], 'text' => $p['text']], $parts), true);
            }
        }
        $out = $from = [];
        foreach (self::rank($pieces, $terms) as $piece) {
            if (($from[$piece->id] = ($from[$piece->id] ?? 0) + 1) <= self::EACH) {
                $out[] = $piece;
            }
            if (count($out) === $most) {
                break;
            }
        }

        return $out;
    }

    /**
     * Replies elsewhere on the site, best answers first. The helper's own only when someone marked one as the best answer:
     * it would learn from itself. Members who don't take part aren't in it (Thread).
     *
     * @return list<Passage>
     */
    public function discussions(string $words, ?User $reader, int $not, int $most = 2): array
    {
        $found = $this->search->anyOf($words, $reader, 20);
        $ids = array_map(fn (string $k): int => (int) substr($k, 1), array_filter($found, fn (string $k): bool => $k[0] === 'r'));
        $of = Reply::query()->whereIn('id', $ids ?: [0])->pluck('post_id', 'id');
        $posts = [];
        foreach ($found as $key) {
            $id = (int) substr($key, 1);
            $post = $key[0] === 'p' ? $id : $of->get($id);
            if ($post !== null && $post !== $not) {
                $posts[$post] ??= [];
                if ($key[0] === 'r') {
                    $posts[$post][] = $id;
                }
            }
        }
        // Only where there's a reply to read.
        $solved = Post::query()->whereIn('id', array_keys($posts) ?: [0])->whereNotNull('solved_reply_id')->pluck('id')->flip();
        $posts = array_slice(array_filter($posts, fn (array $replies, int $id): bool => $replies !== [] || $solved->has($id), ARRAY_FILTER_USE_BOTH), 0, self::THREADS, true);
        $open = Post::query()->whereIn('id', array_keys($posts) ?: [0])->with(['author.assignedRoles', 'tags', 'group'])->get()->keyBy('id');
        $best = $other = [];
        foreach ($posts as $id => $replies) {
            $post = $open->get($id);
            if ($post === null || $post->hidden_at !== null || ! $this->access->canRead($reader, $post) || ! Thread::takesPart($post->author, $post, $this->setup)) {
                continue;
            }
            $thread = new Thread($post, $this->setup, $this->access);
            foreach (array_unique(array_filter([(int) $post->solved_reply_id, ...array_slice($replies, 0, 1)])) as $replyId) {
                $reply = $thread->replies->firstWhere('id', $replyId);
                $solved = $replyId === $post->solved_reply_id;
                if ($reply === null || $thread->text($replyId) === Thread::NOT_IN || ($this->setup->is($reply->user_id) && ! $solved)) {
                    continue;
                }
                // Only its own words: what it quotes is somebody else's. A best answer gives no commands: with two accounts
                // one person can ask, answer and mark it.
                $text = trim((string) preg_replace('/^> .*\n?/m', '', $thread->text($replyId)));
                $passage = new Passage(Passage::REPLY, $replyId, $thread->title, [['url' => $post->url().'#r'.$replyId, 'heading' => '', 'text' => self::cut($text)]], $thread->isStaff($reply->user_id));
                $solved ? $best[] = $passage : $other[] = $passage;
            }
        }

        return array_slice([...$best, ...$other], 0, $most);
    }

    /** The start of a long text, with a mark where it was cut: half a command there isn't one (Literal). */
    private static function cut(string $text): string
    {
        return mb_strlen($text) > self::LONG ? mb_substr($text, 0, self::LONG).' […]' : $text;
    }

    /** @return list<non-empty-list<array{id: string|null, heading: string, text: string}>> short parts that follow each other together, long ones cut */
    private static function pieces(KbArticle $article): array
    {
        $pieces = [];
        $size = self::LONG + 1;
        foreach (ArticleText::parts((string) $article->body) as $i => $part) {
            $text = $i === 0 && (string) $article->summary !== '' ? trim($article->summary."\n".$part['text']) : $part['text'];
            for ($rest = $text; ; $rest = ltrim(mb_substr($rest, self::LONG))) {
                $one = self::cut($rest);
                if ($size + mb_strlen($one) > self::LONG) {
                    $pieces[] = [];
                    $size = 0;
                }
                $pieces[array_key_last($pieces)][] = ['id' => $part['id'], 'heading' => $part['heading'], 'text' => $one];
                $size += mb_strlen($one);
                if (mb_strlen($rest) <= self::LONG) {
                    break;
                }
            }
        }

        return array_values(array_filter($pieces));
    }

    /**
     * How often each word is in a piece, for its length, a rare word counting for more (BM25). The title and the headings
     * count several times.
     *
     * @param  list<Passage>  $pieces
     * @param  list<string>  $terms
     * @return list<Passage>
     */
    private static function rank(array $pieces, array $terms): array
    {
        if ($pieces === [] || $terms === []) {
            return [];
        }
        $times = $length = [];
        $in = array_fill(0, count($terms), 0);
        foreach ($pieces as $n => $piece) {
            $text = implode("\n", array_column($piece->parts, 'text'));
            $heads = implode("\n", array_column($piece->parts, 'heading'));
            $length[$n] = max(1, mb_strlen($text));
            foreach ($terms as $t => $term) {
                $word = '/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'/iu';
                $times[$n][$t] = (int) preg_match_all($word, $text) + 2 * (int) preg_match_all($word, $heads) + 4 * (int) preg_match_all($word, $piece->title);
                $in[$t] += (int) ($times[$n][$t] > 0);
            }
        }
        $all = count($pieces);
        $mean = array_sum($length) / $all;
        $out = [];
        foreach ($pieces as $n => $piece) {
            $score = 0.0;
            foreach ($in as $t => $some) {
                $f = $times[$n][$t];
                $score += log(1 + ($all - $some + 0.5) / ($some + 0.5)) * $f * 2.2 / ($f + 1.2 * (0.5 + 0.5 * $length[$n] / $mean));
            }
            if ($score > 0) {
                $out[] = new Passage($piece->type, $piece->id, $piece->title, $piece->parts, $piece->commands, $score);
            }
        }
        usort($out, fn (Passage $a, Passage $b): int => [$b->score, $a->id] <=> [$a->score, $b->id]);

        return $out;
    }
}
