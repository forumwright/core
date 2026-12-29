<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Pages\Block;
use Forumwright\Pages\Field;

/** A row of links, to parts of this page or anywhere else. It can sit on the edge of the block above it. */
final class Jump extends Block
{
    public function type(): string
    {
        return 'jump';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_jump');
    }

    public function icon(): string
    {
        return 'link';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.jump';
    }

    public function layouts(): array
    {
        return ['row' => __('forumwright::pages.layout_row'), 'edge' => __('forumwright::pages.layout_edge')];
    }

    public function fields(): array
    {
        return [Field::items('items', __('forumwright::pages.field_links'), __('forumwright::pages.field_link'), [Field::button('link', __('forumwright::pages.field_link'))], 12)];
    }

    public function starter(): array
    {
        return ['items' => array_map(fn (string $to, string $label): array => ['link' => ['label' => __($label), 'to' => $to]], ['discussions', 'groups'], ['forumwright::discussions.discussions', 'forumwright::groups.groups'])];
    }

    public function hasTone(): bool
    {
        return false;
    }
}
