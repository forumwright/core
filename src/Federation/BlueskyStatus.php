<?php

namespace Forumwright\Federation;

use Forumwright\Links\SafeFetcher;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What really happened on Bluesky: whether a bridged member (or the community, owner 0) is there, their latest posts
 * and counts, what the bridge told them, and how far each post the community sent got. Read from Bluesky's public API
 * in the queue, at most every 15 minutes, never while a page renders.
 */
final class BlueskyStatus
{
    private const API = 'https://public.api.bsky.app/xrpc/';

    private const FRESH_MINUTES = 15;

    /** The bridge refuses accounts younger than this. */
    private const OLD_ENOUGH_DAYS = 7;

    /** How long Bluesky takes an edit. */
    private const EDIT_MINUTES = 5;

    /** Asked this often without getting there: we stop, and they decide when to ask again. */
    public const MAX_TRIES = 4;

    public function __construct(private readonly SafeFetcher $fetcher, private readonly Bluesky $bluesky, private readonly Fed $fed, private readonly Settings $settings) {}

    /** What we know about an account now; asks for a fresh look in the background when that's old. */
    public function account(?User $user): ?object
    {
        if (! $this->bluesky->bridged($user)) {
            return null;
        }
        $id = $user === null ? 0 : (int) $user->id;
        $row = DB::table('fed_bluesky_accounts')->where('owner_id', $id)->first();
        if (($row->checked_at ?? null) === null || Carbon::parse($row->checked_at)->lt(now()->subMinutes(self::FRESH_MINUTES))) {
            if (Cache::add('fed:bluesky:look:'.$id, 1, 300)) {
                CheckBluesky::dispatch($id);
            }
        }

        $asked = ($row->asked_at ?? null) ? Carbon::parse($row->asked_at) : null;
        $waiting = $user !== null && ($row->confirmed_at ?? null) === null;
        $last = (int) ($row->tries ?? 1) >= self::MAX_TRIES;

        return (object) [
            'on' => ($row->confirmed_at ?? null) !== null,
            'followers' => (int) ($row->followers ?? 0),
            'checked' => ($row->checked_at ?? null) ? Carbon::parse($row->checked_at) : null,
            'note' => $row->note ?? null,
            'posts' => collect((array) json_decode((string) ($row->feed ?? '[]'), true)),
            'again' => $waiting && ! $last ? $this->asksAgain($user, $row->asked_at ?? null) : null,
            // A day for the last answer to come in; then it's up to them.
            'gave_up' => $waiting && $last && ($asked === null || $asked->lte(now()->subDay())),
        ];
    }

    /** Look the account up on Bluesky and keep what's found. */
    public function check(int $ownerId): void
    {
        $user = $ownerId === 0 ? null : User::query()->find($ownerId);
        if (($ownerId !== 0 && $user === null) || ! $this->bluesky->bridged($user)) {
            return;
        }
        $handle = $this->bluesky->handleFor($user);
        $values = ['checked_at' => now()];
        $profile = $this->read('app.bsky.actor.getProfile?actor='.rawurlencode($handle));
        if ($profile !== null && isset($profile['did'])) {
            $values['followers'] = (int) ($profile['followersCount'] ?? 0);
            $feed = $this->read('app.bsky.feed.getAuthorFeed?limit=50&actor='.rawurlencode((string) $profile['did']));
            if ($feed !== null) {
                $items = collect(is_array($feed['feed'] ?? null) ? $feed['feed'] : [])->map(fn ($i) => $this->item($i))->filter()->values();
                $values['feed'] = (string) json_encode($items->take(10)->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                if ($ownerId === 0) {
                    DB::table('fed_bluesky_posts')->whereIn('post_id', $items->pluck('post')->filter()->unique()->values()->all())->whereNull('seen_at')->update(['seen_at' => now()]);
                }
            }
        }
        $this->keep($ownerId, $values);
        if (isset($values['followers'])) {
            DB::table('fed_bluesky_accounts')->where('owner_id', $ownerId)->whereNull('confirmed_at')->update(['confirmed_at' => now()]);
        }
    }

    /** The bridge's own words to a member or the community (it writes when it can't bridge them, and why). */
    public function told(int $ownerId, string $text): void
    {
        $this->keep($ownerId, ['note' => Str::limit($text, 580), 'note_at' => now()]);
    }

    /** @param bool $again one more try; false: they asked themselves, so counting starts over */
    public function asked(int $ownerId, bool $again = false): void
    {
        $tries = $again ? (int) (DB::table('fed_bluesky_accounts')->where('owner_id', $ownerId)->value('tries') ?? 1) + 1 : 1;
        $this->keep($ownerId, ['asked_at' => now(), 'checked_at' => null, 'tries' => $tries]);
    }

    public function forget(int $ownerId): void
    {
        DB::table('fed_bluesky_accounts')->where('owner_id', $ownerId)->delete();
    }

    /** Members the bridge turned down (too new, no picture): asked again once they're old enough, then weekly, a few times, in the queue. */
    public function askAgain(): void
    {
        if (! $this->fed->enabled()) {
            return;
        }
        $left = 100; // per hour; the rest wait for the next one
        User::query()->whereNotNull('fed_bluesky_at')->where('created_at', '<=', now()->subDays(self::OLD_ENOUGH_DAYS))->active()
            ->whereNotIn('id', DB::table('fed_bluesky_accounts')->where(fn ($q) => $q->whereNotNull('confirmed_at')->orWhere('tries', '>=', self::MAX_TRIES))->select('owner_id'))
            ->chunkById(200, function (Collection $users) use (&$left) {
                $asked = DB::table('fed_bluesky_accounts')->whereIn('owner_id', $users->pluck('id')->all())->pluck('asked_at', 'owner_id');
                foreach ($users as $u) {
                    if ($this->fed->shares($u) && ! $this->asksAgain($u, $asked[$u->id] ?? null)->isFuture()) {
                        CheckBluesky::dispatch((int) $u->id, true);
                        if (--$left === 0) {
                            return false;
                        }
                    }
                }
            });
    }

    /** Look first (they may be there by now); still not: ask the bridge once more. */
    public function checkOrAsk(User $user): void
    {
        $this->check((int) $user->id);
        $row = DB::table('fed_bluesky_accounts')->where('owner_id', $user->id)->first();
        if ($user->fed_bluesky_at !== null && ($row->confirmed_at ?? null) === null && (int) ($row->tries ?? 1) < self::MAX_TRIES && ! $this->asksAgain($user, $row->asked_at ?? null)->isFuture()) {
            $this->bluesky->askOnceMore($user);
            $this->asked((int) $user->id, true);
        }
    }

    /** They pressed "Ask again" after we stopped asking. */
    public function startOver(User $user): bool
    {
        if (! ($this->account($user)->gave_up ?? false)) {
            return false;
        }
        $this->bluesky->askOnceMore($user);
        $this->asked((int) $user->id);

        return true;
    }

    private function asksAgain(User $user, ?string $askedAt): Carbon
    {
        $asked = Carbon::parse($askedAt ?? $user->fed_bluesky_at);
        $old = Carbon::parse($user->created_at)->addDays(self::OLD_ENOUGH_DAYS)->addHour();

        return $asked->lt($old) ? $old : $asked->addWeek();
    }

    /** @return array{sent: int, reached: int, seen: int} how many posts the community sent, and how far they got */
    public function counts(): array
    {
        $r = DB::table('fed_bluesky_posts')->selectRaw('count(*) as sent, count(reached_at) as reached, count(seen_at) as seen')->first();

        return ['sent' => (int) ($r->sent ?? 0), 'reached' => (int) ($r->reached ?? 0), 'seen' => (int) ($r->seen ?? 0)];
    }

    /**
     * @param  Builder<Post>|null  $mine  what whoever looks may read, when it's for their page
     * @return Collection<int, array{title: string, url: string, sent: Carbon, why: string}> the latest posts sent that aren't on Bluesky, and what we know of why
     */
    public function missing(int $limit = 5, ?Builder $mine = null): Collection
    {
        $rows = DB::table('fed_bluesky_posts')->whereNull('seen_at')->orderByDesc('id')->limit($limit)->get();
        $posts = ($mine === null ? Post::query() : clone $mine)->with(['author:id,handle,display_name', 'group'])->whereIn('posts.id', $rows->pluck('post_id')->all())->get()->keyBy('id');
        $there = DB::table('fed_bluesky_accounts')->whereIn('owner_id', $posts->pluck('user_id')->filter()->all())->whereNotNull('confirmed_at')->pluck('owner_id')->flip();

        return $rows->filter(fn (object $r) => $posts->has($r->post_id))->map(function (object $r) use ($posts, $there) {
            $p = $posts[$r->post_id];
            $why = match (true) {
                $r->reached_at === null => 'waiting',
                ! $r->own && ! $there->has($p->user_id) => 'author',
                Carbon::parse($r->sent_at)->gt(now()->subHour()) => 'soon',
                default => 'unknown',
            };

            return ['title' => (string) ($p->title ?: Str::limit((string) $p->search_text, 70)), 'url' => $p->url(), 'sent' => Carbon::parse($r->sent_at), 'why' => $why];
        })->values();
    }

    /**
     * The community sent this post to the bridge: itself ($note says what), or it passed on what the member wrote.
     *
     * @param  array<string, mixed>|null  $note
     */
    public function sent(Post $post, ?array $note): void
    {
        DB::table('fed_bluesky_posts')->insertOrIgnore(['post_id' => $post->id, 'own' => $note !== null, 'sent_at' => now(), 'said' => $note === null ? null : self::print($note)]);
    }

    /**
     * Whether this is the one edit Bluesky takes: something of it changed, it's there for less than five minutes, and
     * it wasn't edited before. Yes only once.
     *
     * @param  array<string, mixed>  $note
     */
    public function editOnce(string $table, string $key, int $id, array $note): bool
    {
        return $this->bluesky->inbox() !== null && DB::table($table)->where($key, $id)->whereNotNull('said')->where('said', '<>', $print = self::print($note))->whereNull('edited_at')
            ->where($table === 'fed_bluesky_posts' ? 'sent_at' : 'due_at', '>', now()->subMinutes(self::EDIT_MINUTES))->update(['said' => $print, 'edited_at' => now()]) === 1;
    }

    /** An edit tried again after that is of no use. */
    public function editable(string $table, string $key, int $id): bool
    {
        return DB::table($table)->where($key, $id)->where('edited_at', '>', now()->subMinutes(self::EDIT_MINUTES))->exists();
    }

    /** @param array<string, mixed> $note */
    public static function print(array $note): string
    {
        return hash('sha256', $note['content'].'|'.($note['attachment'][0]['url'] ?? ''));
    }

    /**
     * The bridge answered that it took what the community sent. A Delete: then we needn't remember it any more.
     *
     * @param  array<string, mixed>  $activity
     */
    public function reached(array $activity): void
    {
        $object = $activity['object'] ?? null;
        $object = is_array($object) && is_array($object['object'] ?? null) ? $object['object'] : $object;
        $id = is_array($object) ? (string) ($object['id'] ?? '') : '';
        if (preg_match('~/ap/notes/([pca])/(\d+)$~', $id, $m)) {
            if (($activity['type'] ?? null) === 'Delete') {
                if ($m[1] === 'a') {
                    DB::table('fed_bluesky_answers')->where('reply_id', (int) $m[2])->whereNotNull('taken_at')->delete();
                }

                return;
            }
            [$table, $key] = $m[1] === 'a' ? ['fed_bluesky_answers', 'reply_id'] : ['fed_bluesky_posts', 'post_id'];
            DB::table($table)->where($key, (int) $m[2])->whereNull('reached_at')->update(['reached_at' => now()]);
        }
    }

    public function own(int $postId): bool
    {
        return DB::table('fed_bluesky_posts')->where('post_id', $postId)->where('own', true)->exists();
    }

    /** False when it's gone already: someone else is telling Bluesky. */
    public function drop(int $postId): bool
    {
        return DB::table('fed_bluesky_posts')->where('post_id', $postId)->delete() > 0;
    }

    /** @param array<string, mixed> $values */
    private function keep(int $ownerId, array $values): void
    {
        DB::table('fed_bluesky_accounts')->upsert([['owner_id' => $ownerId] + $values], ['owner_id'], array_keys($values));
    }

    /** @return array<string, mixed>|null */
    private function read(string $path): ?array
    {
        $got = $this->fetcher->get(self::API.$path, 'json', 1_048_576);
        $doc = $got === null ? null : json_decode($got['body'], true);

        return is_array($doc) ? $doc : null;
    }

    /** @return array<string, mixed>|null one post on Bluesky, as we show it */
    private function item(mixed $i): ?array
    {
        $p = is_array($i) ? ($i['post'] ?? null) : null;
        if (! is_array($p) || ! preg_match('#^at://(did:[a-z0-9:._%-]+)/app\.bsky\.feed\.post/([A-Za-z0-9._~-]+)$#i', (string) ($p['uri'] ?? ''), $m)) {
            return null;
        }
        $record = is_array($p['record'] ?? null) ? $p['record'] : [];
        // The bridge keeps the address each post came from: that's how we know which of ours it is.
        $from = is_string($record['bridgyOriginalUrl'] ?? null) ? $record['bridgyOriginalUrl'] : '';
        $ours = str_starts_with($from, $this->fed->base().'/') && preg_match('~/(?:d|groups/[^/]+|ap/notes/[pc])/(\d+)(?:-[a-z0-9-]*)?$~', $from, $n) ? (int) $n[1] : null;
        $text = trim((string) preg_replace('~\s*https?://\S+\s*$~u', '', (string) ($record['text'] ?? '')));

        return [
            'text' => Str::limit($text, 140), 'url' => 'https://bsky.app/profile/'.$m[1].'/post/'.$m[2], 'post' => $ours,
            'at' => is_string($p['indexedAt'] ?? null) ? $p['indexedAt'] : null, 'repost' => isset($i['reason']),
            'likes' => (int) ($p['likeCount'] ?? 0), 'reposts' => (int) ($p['repostCount'] ?? 0), 'replies' => (int) ($p['replyCount'] ?? 0),
        ];
    }

    public function posting(): bool
    {
        return (bool) $this->settings->get('federation.bluesky_posts', false) && $this->bluesky->bridged(null);
    }
}
