<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Models\Group;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\Field;
use Illuminate\Support\Facades\DB;

final class Groups extends Block
{
    public function type(): string
    {
        return 'groups';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_groups');
    }

    public function icon(): string
    {
        return 'users';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.groups';
    }

    public function layouts(): array
    {
        return ['cards' => __('forumwright::pages.layout_cards'), 'row' => __('forumwright::pages.layout_row')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::many('pick', __('forumwright::pages.field_groups_pick'), 'group', 8),
            Field::slider('count', __('forumwright::pages.field_how_many'), 2, 8),
            Field::toggle('all', __('forumwright::pages.field_all_link')),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_groups'), 'line' => __('forumwright::pages.start_groups_line'), 'count' => 4, 'all' => true];
    }

    public function shelf(): string
    {
        return self::LIVE;
    }

    public function keeps(array $content): int
    {
        return 300;
    }

    public function data(array $content, Audience $who): array
    {
        $all = $who->groups();
        $groups = $content['pick'] !== [] ? $all->only($content['pick'])->sortBy(fn (Group $g): int => (int) array_search($g->id, $content['pick'], true))->values() : $all->reject(fn (Group $g): bool => $g->isPrivate())->values();
        $groups = $groups->take($content['count']);
        // Three faces each, read once for all of them: the newest members of each group.
        $faces = collect();
        if ($groups->isNotEmpty()) {
            $ids = DB::query()->fromSub(DB::table('group_members')->whereIn('group_id', $groups->pluck('id')->all())->where('state', 'active')
                ->selectRaw('group_id, user_id, row_number() over (partition by group_id order by user_id desc) as n'), 'm')->where('n', '<=', 3)->get(['group_id', 'user_id']);
            $people = $who->people()->whereIn('id', $ids->pluck('user_id')->unique()->all())->get(['id', 'handle', 'display_name', 'avatar_path'])->keyBy('id');
            $faces = $ids->groupBy('group_id')->map(fn ($rows) => $rows->map(fn ($r) => $people->get($r->user_id))->filter()->values());
        }

        return ['groups' => $groups, 'faces' => $faces, 'total' => $all->count()];
    }
}
