<?php

namespace Forumwright\Embeds\Places;

use Forumwright\Embeds\Place;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class Groups implements Place
{
    private const FACES = 4;

    public function __construct(private readonly GroupAccess $access) {}

    public function key(string $path, string $part): ?string
    {
        return preg_match('~^groups/([a-z0-9-]+)$~', $path, $m) ? $m[1] : null;
    }

    public function open(array $keys, ?User $reader): array
    {
        // A course's own group is reached through the course only.
        $groups = Group::query()->whereIn('slug', $keys)->whereNull('course_id')->get();
        $this->access->preload($reader, $groups);
        $groups = $groups->filter(fn (Group $g): bool => $this->access->canView($reader, $g))->keyBy('id');
        if ($groups->isEmpty()) {
            return [];
        }
        $week = DB::table('posts')->whereIn('group_id', $groups->keys())->whereNull('hidden_at')->where('created_at', '>=', now()->subWeek())
            ->groupBy('group_id')->selectRaw('group_id, count(*) as n')->pluck('n', 'group_id');
        // The newest few of each, in one go. Numbering all members took 25 ms for a group of 50,000; this reads only these rows. A few
        // more than it shows: some may be suspended, or not have arrived yet.
        $newest = $groups->keys()->map(fn (int $id) => DB::query()->fromSub(DB::table('group_members')->where('group_id', $id)
            ->where('state', 'active')->orderByDesc('id')->limit(self::FACES * 3)->select(['id', 'group_id', 'user_id']), 'few')->select(['id', 'group_id', 'user_id']))
            ->reduce(fn (?Builder $all, Builder $one): Builder => $all?->unionAll($one) ?? $one)->get()->sortByDesc('id');
        $users = User::query()->active()->people()->fromHere()->arrived()->whereIn('id', $newest->pluck('user_id')->unique())->get(['id', 'handle', 'display_name', 'avatar_path'])->keyBy('id');

        return $groups->mapWithKeys(fn (Group $g): array => [$g->slug => ['forumwright::embeds.group', [
            'group' => $g, 'week' => (int) ($week[$g->id] ?? 0),
            'people' => $newest->where('group_id', $g->id)->map(fn ($m) => $users->get($m->user_id))->filter()->take(self::FACES)->values(),
        ]]])->all();
    }
}
