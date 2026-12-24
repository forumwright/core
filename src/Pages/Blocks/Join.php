<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class Join extends Block
{
    public function type(): string
    {
        return 'join';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_join');
    }

    public function icon(): string
    {
        return 'btn';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.join';
    }

    public function layouts(): array
    {
        return ['picture' => __('forumwright::pages.layout_picture'), 'accent' => __('forumwright::pages.layout_accent'), 'dark' => __('forumwright::pages.layout_dark'), 'side' => __('forumwright::pages.layout_beside')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::button('button', __('forumwright::pages.field_button')),
            Field::button('second', __('forumwright::pages.field_button_two')),
            Field::picture('picture', __('forumwright::pages.field_picture'))->when('layout', 'picture'),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_join_heading'), 'line' => __('forumwright::pages.start_join_line'), 'button' => ['label' => __('forumwright::pages.start_join'), 'to' => 'join'], 'picture' => ['art' => 'camp', 'x' => 50, 'y' => 74]];
    }

    public function hasTone(): bool
    {
        return false;
    }
}
