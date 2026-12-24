<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Activity\Pulse;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class Waiting extends Block
{
    public function type(): string
    {
        return 'waiting';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_waiting');
    }

    public function icon(): string
    {
        return 'clock';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.waiting';
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::slider('count', __('forumwright::pages.field_how_many'), 3, 6),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_waiting'), 'line' => __('forumwright::pages.start_waiting_line'), 'count' => 3];
    }

    public function shelf(): string
    {
        return self::LIVE;
    }

    public function keeps(array $content): int
    {
        return 60;
    }

    public function data(array $content, Audience $who): array
    {
        $posts = app(Pulse::class)->waiting($who->posts(), $content['count'] + 3)->load('author:id,handle,display_name,avatar_path');

        return ['posts' => $who->unmuted($posts)->take($content['count'])];
    }
}
