<?php

namespace Forumwright\Activity;

use Forumwright\Door\Door;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * "3 members · 2 groups · 4 posts today" at the top of the front page. Counted once a minute for everybody, not
 * for each reader: signed in, it's what any member can see, and signed out, what any visitor can. So the page asks
 * one question however big the community is, and nobody learns from a number what's going on in a closed area.
 */
final class Numbers
{
    private const SECONDS = 60;

    public function __construct(private readonly Visible $visible) {}

    /** @return array{members: int, groups: int, today: int} */
    public function for(?User $viewer): array
    {
        return Cache::remember('forumwright:numbers:'.match (true) {
            $viewer !== null => 'member', app(Door::class)->closed() => 'stranger', default => 'visitor',
        }, self::SECONDS, function () use ($viewer): array {
            $seen = $this->visible->for($viewer === null ? null : TagAccess::newcomer(), mutes: false);

            return [
                'members' => User::query()->active()->people()->fromHere()->arrived()->count(),
                'groups' => $seen['groups']->count(),
                'today' => $seen['posts']->where('created_at', '>=', now()->startOfDay())->count(),
            ];
        });
    }
}
