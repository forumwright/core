<?php

namespace Forumwright\Activity;

use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The forum sidebar's widgets: Online now, Hot discussions, Newest members and Community stats. The sitewide ones
 * are cached for a minute (online) or five (newest, stats); Hot comes from what this viewer may see. An admin turns
 * each one on or off in Site settings.
 */
final class Sidebar
{
    public const WIDGETS = ['online', 'hot', 'newest', 'stats'];

    public const ONLINE_MINUTES = 5;

    public function __construct(private readonly Settings $settings) {}

    public function shows(string $widget): bool
    {
        return (bool) $this->settings->get('sidebar.'.$widget, true);
    }

    /** @return array{count: int, people: Collection<int, User>, peak: array{n: int, at: int}|null} */
    public function online(): array
    {
        $now = Cache::remember('forumwright:sidebar:online', 60, function () {
            $q = User::query()->active()->people()->fromHere()->where('show_online', true)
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
        $ids = Cache::remember('forumwright:sidebar:newest', 300, fn () => User::query()->active()->people()->fromHere()
            ->whereNotNull('email_verified_at')->latest('id')->limit(5)->pluck('id')->all());

        return $ids === [] ? collect() : User::query()->whereIn('id', $ids)->orderByDesc('id')->get(['id', 'handle', 'display_name', 'avatar_path', 'created_at']);
    }

    /** @return array{discussions: int, replies: int, members: int} */
    public function stats(): array
    {
        return Cache::remember('forumwright:sidebar:stats', 300, fn () => [
            'discussions' => Post::query()->whereNull('hidden_at')->count(),
            'replies' => DB::table('replies')->whereNull('hidden_at')->count(),
            'members' => User::query()->active()->people()->fromHere()->count(),
        ]);
    }
}
