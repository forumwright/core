<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Activity\Sidebar;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class People extends Block
{
    public function type(): string
    {
        return 'people';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_people');
    }

    public function icon(): string
    {
        return 'heart';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.people';
    }

    public function layouts(): array
    {
        return ['faces' => __('forumwright::pages.layout_faces'), 'cards' => __('forumwright::pages.layout_cards')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::choice('who', __('forumwright::pages.field_show'), ['new' => __('forumwright::pages.field_who_new'), 'here' => __('forumwright::pages.field_who_here')]),
            Field::slider('count', __('forumwright::pages.field_how_many'), 4, 12),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_people'), 'line' => __('forumwright::pages.start_people_line'), 'who' => 'new', 'count' => 8];
    }

    public function shelf(): string
    {
        return self::LIVE;
    }

    public function keeps(array $content): int
    {
        return $content['who'] === 'here' ? 60 : 300;
    }

    public function data(array $content, Audience $who): array
    {
        $columns = ['id', 'handle', 'display_name', 'avatar_path', 'bio', 'created_at'];
        $people = $content['who'] === 'here'
            ? $who->people()->whereIn('id', app(Sidebar::class)->online()['people']->pluck('id')->all())->limit($content['count'])->get($columns)
            : $who->people()->latest('id')->limit($content['count'])->get($columns);

        return ['people' => $people];
    }
}
