<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Activity\Sidebar;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

final class Welcome extends Block
{
    public function type(): string
    {
        return 'welcome';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_welcome');
    }

    public function icon(): string
    {
        return 'pic';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.welcome';
    }

    public function layouts(): array
    {
        return ['behind' => __('forumwright::pages.layout_behind'), 'beside' => __('forumwright::pages.layout_beside'), 'center' => __('forumwright::pages.layout_center'), 'plain' => __('forumwright::pages.layout_plain')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::button('button', __('forumwright::pages.field_button')),
            Field::button('second', __('forumwright::pages.field_button_two')),
            Field::picture('picture', __('forumwright::pages.field_picture'))->when('layout', 'behind', 'beside', 'center'),
            Field::slider('shade', __('forumwright::pages.field_shade'), 0, 100)->when('layout', 'behind'),
            Field::toggle('here', __('forumwright::pages.field_here'))->when('layout', 'behind', 'beside', 'plain'),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_welcome'), 'line' => __('forumwright::pages.start_welcome_line'), 'button' => ['label' => __('forumwright::pages.start_join'), 'to' => 'join'], 'second' => ['label' => __('forumwright::pages.start_look'), 'to' => 'discussions'], 'picture' => ['art' => 'dawn', 'x' => 50, 'y' => 70], 'shade' => 85, 'here' => true];
    }

    public function hasTone(): bool
    {
        return false;
    }

    public function opens(): bool
    {
        return true;
    }

    /** It opens the page. Only who's here right now comes from inside, and that's left out for them. */
    public function forStrangers(): bool
    {
        return true;
    }

    /** Only who's here now changes by itself. */
    public function keeps(array $content): ?int
    {
        return ! empty($content['here']) ? 60 : null;
    }

    public function data(array $content, Audience $who): array
    {
        return ['now' => $who->outside() ? null : app(Sidebar::class)->online()];
    }
}
