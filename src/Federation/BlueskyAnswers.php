<?php

namespace Forumwright\Federation;

use Forumwright\Content\RichText;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Networks\Answers;
use Forumwright\Networks\Outlet;
use Forumwright\Networks\Outsiders;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Members who aren't on Bluesky answer there through the community's account, with their name in front, once they
 * said yes to that. Only if the owner turned it on, in a discussion that is on Bluesky, while the community posts there,
 * and from someone who has had something approved here.
 */
final class BlueskyAnswers implements Outlet
{
    /** Seconds between two: what the bridge takes from one account. */
    private const PACE = 5;

    /** Taken back in one go: a minute's worth. */
    private const AT_ONCE = 12;

    /** Days to keep asking a bridge that doesn't say it deleted something. */
    private const GIVE_UP = 30;

    /** Bluesky takes 300 characters in all. */
    private const LONGEST = 300;

    public function __construct(private readonly Container $app, private readonly Bluesky $bluesky, private readonly BlueskyStatus $status, private readonly Fed $fed, private readonly Settings $settings) {}

    public function connected(): array
    {
        return $this->fed->enabled() && $this->settings->get('federation.bluesky_answers', false) && $this->status->posting() ? ['bluesky'] : [];
    }

    /** New discussions aren't asked about: the community posts their title and link itself, as it always did. */
    public function reaches(?Tag $tag, ?Post $in): array
    {
        return $in !== null && $this->connected() !== [] && $this->there($in) !== null ? ['bluesky'] : [];
    }

    public function posted(Post|Reply $subject): void
    {
        if (! $subject instanceof Reply || $this->connected() === [] || ! $this->wanted($subject) || $this->answers($subject) === null || $this->bluesky->inbox() === null) {
            return;
        }
        $last = DB::table('fed_bluesky_answers')->max('due_at');
        $now = now()->startOfSecond(); // the database keeps no more than that
        $due = $last === null ? $now : Carbon::parse($last)->addSeconds(self::PACE)->max($now);
        // One held by the spam check while it waited its turn gets a new turn once it's approved.
        if (DB::table('fed_bluesky_answers')->insertOrIgnore(['reply_id' => $subject->id, 'author_id' => $subject->user_id, 'due_at' => $due]) === 1
            || DB::table('fed_bluesky_answers')->where('reply_id', $subject->id)->whereNull('said')->update(['due_at' => $due]) === 1) {
            SendBlueskyAnswer::dispatch((int) $subject->id)->delay($due);
        }
    }

    public function send(int $replyId): void
    {
        $note = $this->document($replyId);
        if ($note === null || ($bridge = $this->bluesky->inbox()) === null || DB::table('fed_bluesky_answers')->where('reply_id', $replyId)->whereNull('said')->where('due_at', '<=', now())->update(['said' => BlueskyStatus::print($note)]) === 0) {
            return; // not its turn yet (a later one is coming), or it went already
        }
        Deliver::dispatch(['site', 0], [$bridge], $this->docs()->create($note));
    }

    /** Bluesky takes one edit, soon after. One still waiting its turn goes with its new words anyway. */
    public function edited(Post|Reply $subject): void
    {
        if ($subject instanceof Reply && $this->connected() !== [] && ($note = $this->document((int) $subject->id)) !== null
            && $this->status->editOnce('fed_bluesky_answers', 'reply_id', (int) $subject->id, $note)) {
            Deliver::dispatch(['site', 0], [(string) $this->bluesky->inbox()], $this->docs()->update($note + ['updated' => now()->toIso8601ZuluString()]));
        }
    }

    public function removed(Post|Reply $subject): void
    {
        $this->takeBackSoon(DB::table('fed_bluesky_answers')->when($subject instanceof Reply,
            fn (Builder $q) => $q->where('reply_id', $subject->id),
            fn (Builder $q) => $q->whereIn('reply_id', DB::table('replies')->where('post_id', $subject->id)->select('id'))));
    }

    public function reacted(Post|Reply $subject): void {}

    public function stopped(User $user, string $network): void
    {
        if ($network === 'bluesky') {
            $this->takeBackSoon(DB::table('fed_bluesky_answers')->where('author_id', $user->id));
        }
    }

    public function recheck(): void {}

    /**
     * Everything a guest can't read here any more, or whose author changed their mind, comes down there too.
     *
     * @return int|null as askToDelete()
     */
    public function recall(): ?int
    {
        DB::table('fed_bluesky_answers')->whereNull('taken_at')->select(['id', 'reply_id'])->chunkById(200, function ($rows) {
            $replies = Reply::query()->with(['author', 'post.group', 'post.tags'])->whereIn('id', $rows->pluck('reply_id')->all())->get()->keyBy('id');
            $gone = $rows->reject(fn (object $r) => $replies->has($r->reply_id) && $this->wanted($replies[$r->reply_id], held: true));
            if ($gone->isNotEmpty()) {
                $this->takeBack(DB::table('fed_bluesky_answers')->whereIn('id', $gone->pluck('id')->all()));
            }
        });

        return $this->askToDelete();
    }

    /**
     * Asks the bridge to delete the next few that were taken back. Each stays on the list until the bridge says it did
     * (BlueskyStatus::reached): whatever was down or turned off meanwhile, it's asked again a day later.
     *
     * @return int|null seconds until the next few; null: none are waiting
     */
    public function askToDelete(): ?int
    {
        if (! $this->fed->enabled() || ($bridge = $this->bluesky->inbox()) === null) {
            return null; // the hourly look tries again
        }
        $left = DB::table('fed_bluesky_answers')->where('taken_at', '<', now()->subDays(self::GIVE_UP))->delete();
        if ($left > 0) {
            Log::warning('Forumwright: the Bluesky bridge never said it deleted these answers.', ['count' => $left]);
        }
        $waiting = fn () => DB::table('fed_bluesky_answers')->whereNotNull('taken_at')->where(fn (Builder $q) => $q->whereNull('asked_at')->orWhere('asked_at', '<', now()->subDay()));
        $last = DB::table('fed_bluesky_answers')->max('asked_at');
        $now = now()->startOfSecond();
        $at = $last === null ? $now : Carbon::parse($last)->addSeconds(self::PACE)->max($now);
        $rows = $waiting()->orderBy('id')->limit(self::AT_ONCE + 1)->get(['id', 'reply_id']);
        foreach ($rows->take(self::AT_ONCE) as $row) {
            if ($waiting()->where('id', $row->id)->update(['asked_at' => $at]) === 1) {
                Deliver::dispatch(['site', 0], [$bridge], $this->docs()->deleteCommunity($this->docs()->answerId((int) $row->reply_id)))->delay($at);
                $at = $at->copy()->addSeconds(self::PACE);
            }
        }

        return $rows->count() > self::AT_ONCE ? max(1, (int) now()->diffInSeconds($at)) : null;
    }

    public function sent(Post $post, array $replyIds): array
    {
        // Also after the owner turned it off: what's there stays there.
        $on = $replyIds === [] || ! $this->fed->enabled() || ! $this->status->posting() ? [] : DB::table('fed_bluesky_answers')->whereIn('reply_id', $replyIds)->whereNotNull('reached_at')->whereNull('taken_at')->pluck('reply_id')->all();

        return ['post' => [], 'replies' => array_fill_keys(array_map(intval(...), $on), ['bluesky'])];
    }

    public function out(\DateTimeInterface $since): array
    {
        return []; // counted with the community's own posts
    }

    /** Nothing to pick: what the owner turns on here only ever goes out, and Bluesky itself always goes both ways. */
    public function directions(): array
    {
        return [];
    }

    public function pairs(): array
    {
        return [];
    }

    public function turn(string $network, string $way, ?int $pair): void {}

    public function troubles(): array
    {
        return [];
    }

    /** @return list<array<string, mixed>> what the community said there for them, for their own download */
    public function sentFor(User $user): array
    {
        return DB::table('fed_bluesky_answers')->where('author_id', $user->id)->orderBy('id')->get(['reply_id', 'due_at', 'said', 'edited_at', 'reached_at'])
            ->map(fn (object $r) => ['network' => 'bluesky', 'reply' => (int) $r->reply_id, 'id_there' => $this->docs()->answerId((int) $r->reply_id), 'sent' => $r->said === null ? null : $r->due_at, 'edited' => $r->edited_at, 'arrived' => $r->reached_at])->values()->all();
    }

    /** It waited its turn: still wanted? Not when it was taken back, hidden, or its author said no since. */
    public function current(int $replyId): bool
    {
        $reply = DB::table('fed_bluesky_answers')->where('reply_id', $replyId)->whereNull('taken_at')->exists() ? Reply::query()->with(['author', 'post.group', 'post.tags'])->find($replyId) : null;

        return $reply !== null && $this->connected() !== [] && $this->wanted($reply);
    }

    /** @return array<string, mixed>|null what it says there */
    public function document(int $replyId): ?array
    {
        return $this->current($replyId) ? $this->note(Reply::query()->with(['author', 'post.group'])->findOrFail($replyId)) : null;
    }

    /** Through the community: from a member who isn't there themselves, said yes, and didn't keep this one here. */
    private function wanted(Reply $r, bool $held = false): bool
    {
        // What's there stays when they join Bluesky themselves later ($held: what was already sent).
        return $r->via === null && $r->fed_object === null && ! $r->keptFrom('bluesky') && $this->fed->shares($r->author) && ($held || ! $this->bluesky->bridged($r->author))
            && $this->app->make(Answers::class)->shares($r->author, 'bluesky') && $this->docs()->open($r, $held)
            && ($held || Outsiders::approved($r->author, $r)); // someone new speaks for themselves first, not through the community
    }

    /** What this discussion is on Bluesky: it began there, the community posted it, or its author did. Null: it isn't there. */
    private function there(Post $post): ?string
    {
        return match (true) {
            $post->via === 'bluesky' => $post->fed_object,
            $post->via !== null => null,
            $this->status->own((int) $post->id) => $this->docs()->communityNoteId((int) $post->id),
            $this->onTheirOwn($post) => $this->docs()->noteId($post),
            default => null,
        };
    }

    /** What an answer hangs under there: the reply it answers if that's there, else the discussion. */
    private function answers(Reply $r): ?string
    {
        $parent = $r->parent_id === null ? null : Reply::query()->with('author')->find($r->parent_id);

        return match (true) {
            $parent === null => null,
            $parent->via === 'bluesky' => $parent->fed_object,
            DB::table('fed_bluesky_answers')->where('reply_id', $parent->id)->whereNotNull('said')->whereNull('taken_at')->exists() => $this->docs()->answerId((int) $parent->id),
            $this->onTheirOwn($parent) => $this->docs()->noteId($parent),
            default => null,
        } ?? $this->there($r->post);
    }

    private function onTheirOwn(Post|Reply $s): bool
    {
        return $s->author !== null && $this->bluesky->bridged($s->author) && ! $s->keptFrom('bluesky') && $this->app->make(SentNotes::class)->find($s) !== null;
    }

    /** @return array<string, mixed> */
    private function note(Reply $r): array
    {
        $url = $this->docs()->shortUrl($r->post).'#r'.$r->id;
        $name = Str::limit((string) $r->author?->display_name, 40, '…');
        $text = Str::limit(RichText::plain((string) $r->body), self::LONGEST - mb_strlen($name.$url) - 6, '…', preserveWords: true);

        return $this->docs()->communityAnswer($r, (string) $this->answers($r), '<p>'.e($name.': '.$text).'</p><p><a href="'.e($url).'">'.e($url).'</a></p>', $url);
    }

    /**
     * What never went out is forgotten; the rest is marked, in the same transaction as whatever takes it away, and
     * stays home from now on. Nothing says whose it was any more.
     */
    private function takeBack(Builder $answers): int
    {
        $answers->clone()->whereNull('said')->delete();

        return $answers->clone()->whereNull('taken_at')->update(['taken_at' => now(), 'author_id' => null]);
    }

    private function takeBackSoon(Builder $answers): void
    {
        if ($this->takeBack($answers) > 0) {
            RecallPosts::dispatch(false)->afterCommit();
        }
    }

    private function docs(): Documents
    {
        return $this->app->make(Documents::class);
    }
}
