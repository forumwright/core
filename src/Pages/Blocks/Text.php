<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class Text extends Block
{
    public function type(): string
    {
        return 'text';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_text');
    }

    public function icon(): string
    {
        return 'text';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.text';
    }

    public function layouts(): array
    {
        return ['one' => __('forumwright::pages.layout_one_column'), 'two' => __('forumwright::pages.layout_two_columns'), 'say' => __('forumwright::pages.layout_say')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::rich('text', __('forumwright::pages.field_text')),
            Field::rich('more', __('forumwright::pages.field_text_two'))->when('layout', 'two'),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_text'), 'text' => '<p>'.e(__('forumwright::pages.start_text_body')).'</p>', 'more' => '<p>'.e(__('forumwright::pages.start_text_body')).'</p>'];
    }
}
