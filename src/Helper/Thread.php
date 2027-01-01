<?php

namespace Forumwright\Helper;

use Forumwright\Forum\PostAccess;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One discussion as the AI may read it. Posts of members who don't take part, and of people on other networks (unless the
 * owner turned that on), are only "a post by a member who doesn't take part", quotes of them included. Names are replaced
 * (Scrub). Held and removed posts aren't in it at all.
 */
final class Thread
{
    /** Characters of the whole discussion: about 1,500 tokens. The first post keeps up to the first number. */
    private const FIRST = 2500;

    private const ALL = 6000;

    /** Replies read, newest first. */
    private const REPLIES = 60;

    /** Characters of one post that go through: the start, and the end. No more than that is ever sent. */
    private const HEAD = 6000;

    private const TAIL = 3000;

    /** Bytes of posts that must stay out, to look for quotes of them. With more than that nothing here is read at all. */
    private const COMPARED = 1_500_000;

    public const NOT_IN = '[a post by a member who doesn’t take part]';

    /** @var Collection<int, Reply> the ones people can see, oldest first */
    public readonly Collection $replies;

    /** @var array<int, string> member => what they're called to the model */
    private array $called = [];

    /** @var array<int, string> reply (0: the post) => what may be sent */
    private array $texts = [];

    public readonly string $title;

    /** Too much to check in time: it stays out of this one. */
    public readonly bool $tooLong;

    public function __construct(public readonly Post $post, private readonly Setup $setup, PostAccess $access)
    {
        $this->replies = Reply::query()->where('post_id', $post->id)->whereNull('hidden_at')->with('author.assignedRoles')->orderByDesc('id')->limit(self::REPLIES)->get()->reverse()->values();
        $post->loadMissing('author.assignedRoles');
        $people = $this->replies->pluck('author')->prepend($post->author)->filter()->unique('id');
        $n = 0;
        $named = [];
        foreach ($people as $user) {
            $this->called[$user->id] = match (true) {
                $setup->is($user) => 'You',
                $access->canModerate($user, $post) => 'Staff',
                default => 'Member '.++$n,
            };
            $named[] = [$user, $this->called[$user->id]];
        }
        $in = $out = [];
        $lost = false;
        $borrowed = $this->borrowed();
        foreach ([$post, ...$this->replies->all()] as $words) {
            $lines = Scrub::lines((string) $words->body);
            if ($setup->is($words->author)) {
                $lines = (string) preg_replace('/\s\x{2060}?\[\d{1,2}\]/u', '', $lines); // the numbers of its sources
            }
            $lost = $lost || ($lines === '' && trim(strip_tags((string) $words->body)) !== ''); // it couldn't be read, so nothing can be compared with it
            if (self::takesPart($words->author, $words, $setup) && ! isset($borrowed[$words instanceof Post ? 0 : $words->id])) {
                $in[$words instanceof Post ? 0 : $words->id] = self::clip($lines);
            } else {
                $out[] = ($words instanceof Post ? $post->title.' ' : '').$lines;
            }
        }
        $this->tooLong = $lost || array_sum(array_map(strlen(...), $out)) > self::COMPARED;
        if ($this->tooLong) {
            $in = [];
        }
        // Nobody can say where a quote comes from: from another discussion, or from words that were changed or deleted since. So
        // it stays only when somebody who takes part said it here.
        $scrub = new Scrub($named, $post->title.' '.implode(' ', $in));
        $this->texts = array_map($scrub->text(...), Scrub::without($in, $out, all: false))
            + array_fill_keys([0, ...$this->replies->pluck('id')->all()], self::NOT_IN);
        $this->title = isset($in[0]) ? $scrub->text((string) $post->title) : '';
    }

    /**
     * The helper's own answers here that were made from a reply by somebody who doesn't take part anymore: their words are in it.
     *
     * @return array<int, true>
     */
    private function borrowed(): array
    {
        $own = $this->replies->filter(fn (Reply $r): bool => $this->setup->is($r->user_id))->pluck('id')->all();
        $sources = $own === [] ? collect() : DB::table('helper_sources')->whereIn('reply_id', $own)->where('source_type', Passage::REPLY)->get(['reply_id', 'source_id']);
        $from = $sources->isEmpty() ? collect() : Reply::query()->whereIn('id', $sources->pluck('source_id')->unique()->all())->with('author')->get()->keyBy('id');

        return array_fill_keys($sources->reject(fn (object $s): bool => ($r = $from->get($s->source_id)) !== null && self::takesPart($r->author, $r, $this->setup))->map(fn (object $s): int => (int) $s->reply_id)->all(), true);
    }

    private static function clip(string $text): string
    {
        if (strlen($text) <= self::HEAD + self::TAIL || mb_strlen($text) <= self::HEAD + self::TAIL) {
            return $text;
        }
        // The end starts at a new line: half a line of a quote wouldn't say that it's one.
        $end = mb_substr($text, -self::TAIL);

        return mb_substr($text, 0, self::HEAD)."\n[…]".(str_contains($end, "\n") ? strstr($end, "\n") : (str_contains($text, "\n> ") || str_starts_with($text, '> ') ? '' : "\n".$end));
    }

    /** Whether AI may read this one. */
    public static function takesPart(?User $author, Post|Reply $words, Setup $setup): bool
    {
        if ($author === null || ! $author->ai_posts) {
            return false;
        }

        return ($words->via === null && $words->fed_object === null && $author->isFromHere()) || $setup->get('outside') === true;
    }

    public function by(?int $user): string
    {
        return $this->called[$user ?? 0] ?? 'Member';
    }

    public function text(int $reply = 0): string
    {
        return $this->texts[$reply] ?? '';
    }

    public function isStaff(?int $user): bool
    {
        return $this->by($user) === 'Staff';
    }

    /**
     * For the model, the newest part first when it's long: what was left out is said, never cut in silence.
     *
     * @return list<array{by: string, text: string}>
     */
    public function material(int $most = self::ALL): array
    {
        $first = $this->text();
        $out = [];
        $left = $most - min(self::FIRST, mb_strlen($first));
        $skipped = max(0, (int) $this->post->replies_count - $this->replies->count());
        foreach ($this->replies->reverse() as $r) {
            $text = $this->text($r->id);
            if ($left <= 0) {
                $skipped++;

                continue;
            }
            $cut = mb_strlen($text) > $left ? mb_substr($text, 0, $left).' […]' : $text;
            $left -= mb_strlen($cut);
            array_unshift($out, ['by' => $this->by($r->user_id), 'text' => $cut]);
        }
        if ($skipped > 0) {
            array_unshift($out, ['by' => '', 'text' => "[{$skipped} earlier replies left out]"]);
        }
        array_unshift($out, ['by' => $this->by($this->post->user_id), 'text' => mb_strlen($first) > self::FIRST ? mb_substr($first, 0, self::FIRST).' […]' : $first]);

        return $out;
    }

    /** @return Collection<int, object{reply_id: int, kind: string}> the helper's own posts here, folded ones too, oldest first */
    public function own(): Collection
    {
        /** @var Collection<int, object{reply_id: int, kind: string}> */
        return DB::table('helper_replies')->where('post_id', $this->post->id)->orderBy('reply_id')->get(['reply_id', 'kind']);
    }
}
