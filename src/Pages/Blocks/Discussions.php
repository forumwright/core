<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Models\Tag;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\Field;
use Illuminate\Support\Facades\DB;

final class Discussions extends Block
{
    public function type(): string
    {
        return 'discussions';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_discussions');
    }

    public function icon(): string
    {
        return 'chat';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.discussions';
    }

    public function layouts(): array
    {
        return ['list' => __('forumwright::pages.layout_one_and_list'), 'cards' => __('forumwright::pages.layout_cards'), 'compact' => __('forumwright::pages.layout_compact')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading')),
            Field::lines('line', __('forumwright::pages.field_line')),
            Field::choice('sort', __('forumwright::pages.field_show'), ['hot' => __('forumwright::pages.field_sort_hot'), 'new' => __('forumwright::pages.field_sort_new')]),
            // Pages::usesTag() looks for this name: a field that keeps a tag is one of these, called "tag". A test holds it.
            Field::one('tag', __('forumwright::pages.field_only_tag'), 'tag'),
            Field::slider('count', __('forumwright::pages.field_how_many'), 3, 12),
            Field::toggle('all', __('forumwright::pages.field_all_link')),
        ];
    }

    public function starter(): array
    {
        return ['heading' => __('forumwright::pages.start_talk'), 'sort' => 'hot', 'count' => 6, 'all' => true];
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
        $tag = $content['tag'] !== null && in_array($content['tag'], $who->tags(), true) ? Tag::query()->find($content['tag']) : null;
        $posts = $who->posts()->whereNotNull('title')->where('title', '<>', '')
            ->when($content['tag'] !== null, fn ($q) => $q->whereIn('id', DB::table('post_tag')->where('tag_id', $tag->id ?? 0)->select('post_id')))
            ->when($content['sort'] === 'hot', fn ($q) => $q->orderByDesc('hot_rank'), fn ($q) => $q->orderByDesc('created_at'))->orderByDesc('id')
            ->with(['author:id,handle,display_name,avatar_path', 'images', 'tags', 'group'])->limit($content['count'] + 4)->get();
        $posts = $who->unmuted($posts)->take($content['count'])->values();
        foreach ($posts as $p) {
            $p->setRelation('tags', $p->tags->filter(fn (Tag $t): bool => in_array($t->id, $who->tags(), true))->values());
        }

        // Its tag is gone, maybe because an older version of the page came back: nothing for visitors, never other discussions.
        $gone = $content['tag'] !== null && $tag === null && Tag::query()->whereKey($content['tag'])->doesntExist();

        return ['posts' => $posts, 'gone' => $gone, 'link' => $tag?->url() ?? route('forumwright.discussions')];
    }
}
