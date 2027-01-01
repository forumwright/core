<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class PictureText extends Block
{
    public function type(): string
    {
        return 'picture-text';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_picture_text');
    }

    public function icon(): string
    {
        return 'side';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.picture-text';
    }

    public function version(): int
    {
        return 2; // without a picture there's no empty frame
    }

    public function layouts(): array
    {
        return ['left' => __('forumwright::pages.layout_picture_left'), 'right' => __('forumwright::pages.layout_picture_right'), 'wide' => __('forumwright::pages.layout_picture_wide')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::items('points', __('forumwright::pages.field_points'), __('forumwright::pages.field_point'), [Field::text('text', __('forumwright::pages.field_text'), 160)], 8, 0),
            Field::choice('ticks', __('forumwright::pages.field_ticks'), ['' => __('forumwright::pages.ticks_round'), 'plain' => __('forumwright::pages.ticks_plain')]),
            Field::lines('note', __('forumwright::pages.field_note'), 240),
            Field::button('button', __('forumwright::pages.field_button')),
            Field::picture('picture', __('forumwright::pages.field_picture')),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_story'), 'line' => __('forumwright::pages.start_story_line'), 'points' => [['text' => __('forumwright::pages.start_point_one')], ['text' => __('forumwright::pages.start_point_two')], ['text' => __('forumwright::pages.start_point_three')]], 'button' => ['label' => __('forumwright::pages.start_story_button'), 'to' => 'discussions'], 'picture' => ['art' => 'forest', 'x' => 50, 'y' => 70]];
    }
}
