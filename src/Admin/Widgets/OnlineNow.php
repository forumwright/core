<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Members\Connections;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Members on the site in the last five minutes, refreshed every 30 seconds. All are counted; named are those who let this person see it. */
final class OnlineNow extends Widget
{
    public const MINUTES = 5;

    protected static ?int $sort = -4;

    protected static bool $isLazy = false;

    protected string $view = 'forumwright::admin.widgets.online-now';

    /** @return array{count: int, people: Collection<int, User>, today: int} */
    public function online(): array
    {
        $since = now()->subMinutes(self::MINUTES);
        $q = User::query()->fromHere()->where('last_seen_at', '>=', $since);

        return [
            'count' => (clone $q)->count(),
            'people' => $q->where($this->shows(...))->orderByDesc('last_seen_at')->limit(14)->get(['id', 'handle', 'display_name', 'avatar_path', 'last_seen_at']),
            'today' => User::query()->fromHere()->where('last_seen_at', '>=', now()->startOfDay())->count(),
        ];
    }

    /**
     * Each member chooses who sees them online, and that goes for staff too: see Connections::seesOnline().
     *
     * @param  Builder<User>  $q
     */
    private function shows(Builder $q): void
    {
        $me = auth()->user();
        $q->where(fn (Builder $q) => $q->where('online_to', 'everyone')->where('show_online', true));
        if ($me instanceof User) {
            $q->orWhere('id', $me->id)->orWhere(fn (Builder $q) => $q->where('online_to', 'connections')->whereIn('id', app(Connections::class)->connectedIds($me)));
        }
    }
}
