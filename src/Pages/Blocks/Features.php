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
            Field::items('items', __('forumwright::pages.field_cards'), __('forumwright::pages.field_card'), [Field::icon('icon', __('forumwright::pages.field_icon')), Field::picture('picture', __('forumwright::pages.field_instead')), Field::text('title', __('forumwright::pages.field_title'), 80), Field::text('chip', __('forumwright::pages.field_chip'), 16), Field::choice('chip_color', __('forumwright::pages.field_chip_color'), ['gold' => __('forumwright::pages.chip_gold'), 'green' => __('forumwright::pages.chip_green')])->whenSet('chip'), Field::lines('text', __('forumwright::pages.field_text'), 500), Field::lines('points', __('forumwright::pages.field_card_list'), 900), Field::text('small', __('forumwright::pages.field_small'), 30), Field::button('button', __('forumwright::pages.field_button')), Field::toggle('marked', __('forumwright::pages.field_marked'))], 8, 1),
            Field::choice('row', __('forumwright::pages.field_in_a_row'), ['' => __('forumwright::pages.row_auto'), 'r2' => '2', 'r3' => '3', 'r4' => '4'])->when('layout', 'cards', 'plain'),
            Field::items('points', __('forumwright::pages.field_checklist'), __('forumwright::pages.field_point'), [Field::text('text', __('forumwright::pages.field_text'), 160)], 10, 0),
            Field::text('list', __('forumwright::pages.field_checklist_heading'), 80)->whenSet('points'),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_features'), 'items' => [['icon' => 'chat', 'title' => __('forumwright::pages.start_feature_talk'), 'text' => __('forumwright::pages.start_feature_talk_text')], ['icon' => 'users', 'title' => __('forumwright::pages.start_feature_groups'), 'text' => __('forumwright::pages.start_feature_groups_text')], ['icon' => 'heart', 'title' => __('forumwright::pages.start_feature_help'), 'text' => __('forumwright::pages.start_feature_help_text')]]];
    }
}
