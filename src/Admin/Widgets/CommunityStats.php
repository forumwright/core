<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The community at a glance: members, discussions, replies (14 days each, as sparklines) and what needs a moderator. */
final class CommunityStats extends StatsOverviewWidget
{
    protected static ?int $sort = -5;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $from = Carbon::today()->subDays(13);
        $daily = function (string $table, ?\Closure $scope = null) use ($from): array {
            $q = DB::table($table)->where('created_at', '>=', $from);
            if ($scope) {
                $scope($q);
            }
            // Counted per day by the database: a busy community's two weeks never come back as rows.
            $rows = $q->selectRaw('date(created_at) as d, count(*) as n')->groupByRaw('date(created_at)')->pluck('n', 'd')
                ->mapWithKeys(fn ($n, $d) => [substr((string) $d, 0, 10) => (int) $n]);

            return collect(range(0, 13))->map(fn (int $d) => (int) ($rows[$from->copy()->addDays($d)->toDateString()] ?? 0))->all();
        };
        $members = $daily('users', fn ($q) => $q->whereNull('fed_remote_actor_id'));
        $threads = $daily('posts', fn ($q) => $q->whereNull('hidden_at'));
        $replies = $daily('replies', fn ($q) => $q->whereNull('hidden_at'));
        $week = fn (array $d) => array_sum(array_slice($d, 7));
        $me = auth()->user();
        $queue = $me instanceof User && ModQueue::canUse($me) ? app(ModQueue::class)->count($me) : null;

        $stats = [
            Stat::make('Members', number_format(User::query()->people()->fromHere()->count()))
                ->description('+'.number_format($week($members)).' this week')->chart($members)->color('primary'),
            Stat::make('Posts and discussions', number_format(DB::table('posts')->whereNull('hidden_at')->count()))
                ->description('+'.number_format($week($threads)).' this week')->chart($threads)->color('primary'),
            Stat::make('Replies', number_format(DB::table('replies')->whereNull('hidden_at')->count()))
                ->description('+'.number_format($week($replies)).' this week')->chart($replies)->color('success'),
        ];
        if ($queue !== null) {
            $stats[] = Stat::make('Waiting for a moderator', number_format($queue))
                ->description($queue ? 'Open the queue' : 'All clear')->color($queue ? 'warning' : 'success')
                ->url($queue ? route('forumwright.moderation') : null);
        }

        return $stats;
    }
}
