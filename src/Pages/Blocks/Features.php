<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class Features extends Block
{
    public function type(): string
    {
        return 'features';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_features');
    }

    public function icon(): string
    {
        return 'grid';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.features';
    }

    public function layouts(): array
    {
        return ['cards' => __('forumwright::pages.layout_cards'), 'plain' => __('forumwright::pages.layout_plain'), 'list' => __('forumwright::pages.layout_list')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::items('items', __('forumwright::pages.field_cards'), __('forumwright::pages.field_card'), [Field::icon('icon', __('forumwright::pages.field_icon')), Field::text('title', __('forumwright::pages.field_title'), 80), Field::lines('text', __('forumwright::pages.field_text'), 240), Field::button('button', __('forumwright::pages.field_button'))], 6, 1),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_features'), 'items' => [['icon' => 'chat', 'title' => __('forumwright::pages.start_feature_talk'), 'text' => __('forumwright::pages.start_feature_talk_text')], ['icon' => 'users', 'title' => __('forumwright::pages.start_feature_groups'), 'text' => __('forumwright::pages.start_feature_groups_text')], ['icon' => 'heart', 'title' => __('forumwright::pages.start_feature_help'), 'text' => __('forumwright::pages.start_feature_help_text')]]];
    }
}
