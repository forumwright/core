<?php

namespace Forumwright\Activity;

use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The forum sidebar's widgets: Online now, Hot discussions, Newest members and Community stats. The sitewide ones
 * are cached for a minute (online) or five (newest, stats); Hot comes from what this viewer may see. An admin turns
 * each one on or off in Site settings.
 */
final class Sidebar
{
    public const WIDGETS = ['online', 'hot', 'newest', 'stats'];

    public const ONLINE_MINUTES = 5;

    private const NEWEST = 'forumwright:sidebar:newest';

    private const MEMBERS = 'forumwright:sidebar:members';

    public function __construct(private readonly Settings $settings) {}

    public function shows(string $widget): bool
    {
        return (bool) $this->settings->get('sidebar.'.$widget, true);
    }

    /** @return array{count: int, people: Collection<int, User>, peak: array{n: int, at: int}|null} */
    public function online(): array
    {
        $now = Cache::remember('forumwright:sidebar:online', 60, function () {
            $q = User::query()->active()->people()->fromHere()->arrived()->where('show_online', true)
                ->where('last_seen_at', '>=', now()->subMinutes(self::ONLINE_MINUTES));

            return ['count' => (clone $q)->count(), 'ids' => $q->orderByDesc('last_seen_at')->limit(12)->pluck('id')->all()];
        });
        $peak = $this->settings->get('stats.online_peak');
        $peak = is_array($peak) && isset($peak['n'], $peak['at']) ? ['n' => (int) $peak['n'], 'at' => (int) $peak['at']] : null;
        if ($now['count'] > ($peak['n'] ?? 0)) {
            $peak = ['n' => $now['count'], 'at' => time()];
            $this->settings->set('stats.online_peak', $peak);
        }
        $people = $now['ids'] === [] ? collect() : User::query()->whereIn('id', $now['ids'])->get(['id', 'handle', 'display_name', 'avatar_path'])
            ->sortBy(fn (User $u) => array_search($u->id, $now['ids'], true))->values();

        return ['count' => $now['count'], 'people' => $people, 'peak' => $peak];
    }

    /**
     * @param  Builder<Post>  $visible  the posts this viewer may see
     * @return Collection<int, Post>
     */
    public function hot(Builder $visible): Collection
    {
        return (clone $visible)->with('group:id,slug')->where('last_reply_at', '>=', now()->subDays(14))->where('replies_count', '>', 0)
            ->orderByDesc('hot_rank')->limit(5)->get(['id', 'title', 'body', 'group_id', 'kind', 'replies_count', 'score']);
    }

    /** @return Collection<int, User> */
    public function newest(): Collection
    {
        return $this->people(Cache::remember(self::NEWEST, 300, $this->newestIds(...)));
    }

    /**
     * The newest members and how many there are, for the pages where people sign in and join: one look in the cache for both.
     *
     * @return array{people: Collection<int, User>, members: int}
     */
    public function door(): array
    {
        $known = Cache::many([self::NEWEST, self::MEMBERS]);
        if ($known[self::NEWEST] === null || $known[self::MEMBERS] === null) {
            $known = [self::NEWEST => $this->newestIds(), self::MEMBERS => User::query()->active()->people()->fromHere()->arrived()->count()];
            Cache::putMany($known, 300);
        }

        return ['people' => $this->people($known[self::NEWEST]), 'members' => (int) $known[self::MEMBERS]];
    }

    /** @return list<int> */
    private function newestIds(): array
    {
        return array_values(User::query()->active()->people()->fromHere()->arrived()->latest('id')->limit(5)->pluck('id')->all());
    }

    /**
     * Read each time: who left, or has a new name or picture, shows at once.
     *
     * @param  list<int>  $ids
     * @return Collection<int, User>
     */
    private function people(array $ids): Collection
    {
        return $ids === [] ? collect() : User::query()->whereIn('id', $ids)->orderByDesc('id')->get(['id', 'handle', 'display_name', 'avatar_path', 'created_at']);
    }

    /**
     * Like Numbers: signed in, what any member can read, and signed out, what any visitor can. Nobody learns from a
     * number what's going on in a closed area.
     *
     * @return array{discussions: int, replies: int, members: int}
     */
    public function stats(?User $viewer): array
    {
        return Cache::remember('forumwright:sidebar:stats:'.($viewer === null ? 'visitor' : 'member'), 300, function () use ($viewer): array {
            $posts = app(Visible::class)->for($viewer === null ? null : TagAccess::newcomer(), mutes: false)['posts']->toBase();
            $said = $posts->selectRaw('count(*) as posts, coalesce(sum('.$posts->getGrammar()->wrap('replies_count').'), 0) as replies')->first();

            return ['discussions' => (int) ($said->posts ?? 0), 'replies' => (int) ($said->replies ?? 0), 'members' => User::query()->active()->people()->fromHere()->arrived()->count()];
        });
    }
}
