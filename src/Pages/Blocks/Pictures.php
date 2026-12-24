<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class Pictures extends Block
{
    public function type(): string
    {
        return 'pictures';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_pictures');
    }

    public function icon(): string
    {
        return 'row';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.pictures';
    }

    public function layouts(): array
    {
        return ['big' => __('forumwright::pages.layout_one_big'), 'even' => __('forumwright::pages.layout_even'), 'words' => __('forumwright::pages.layout_words')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::items('items', __('forumwright::pages.field_pictures'), __('forumwright::pages.field_picture'), [Field::picture('picture', __('forumwright::pages.field_picture')), Field::text('label', __('forumwright::pages.field_label'), 24)->when('layout', 'words'), Field::text('caption', __('forumwright::pages.field_caption'), 120), Field::lines('text', __('forumwright::pages.field_text'), 240)->when('layout', 'words')], 6, 2),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_pictures'), 'items' => [['picture' => ['art' => 'alpine']], ['picture' => ['art' => 'lake', 'x' => 50, 'y' => 78]], ['picture' => ['art' => 'camp', 'x' => 50, 'y' => 70]]]];
    }
}
