<?php

namespace Forumwright\Pages\Blocks;

use Forumwright\Activity\Sidebar;
use Forumwright\Models\Post;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Numbers extends Block
{
    private const NUMBERS = ['members', 'discussions', 'replies', 'groups', 'online', 'answer'];

    public function type(): string
    {
        return 'numbers';
    }

    public function name(): string
    {
        return __('forumwright::pages.block_numbers');
    }

    public function icon(): string
    {
        return 'num';
    }

    public function view(): string
    {
        return 'forumwright::pages.blocks.numbers';
    }

    public function layouts(): array
    {
        return ['row' => __('forumwright::pages.layout_row'), 'cards' => __('forumwright::pages.layout_cards')];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', __('forumwright::pages.field_heading'))->when('layout', 'cards'),
            Field::several('show', __('forumwright::pages.field_numbers'), array_combine(self::NUMBERS, array_map(fn (string $n): string => __('forumwright::pages.number_'.$n), self::NUMBERS))),
        ];
    }

    public function starter(): array
    {
        return ['show' => ['members', 'discussions', 'replies', 'groups']];
    }

    public function shelf(): string
    {
        return self::LIVE;
    }

    public function hasTone(): bool
    {
        return false;
    }

    public function keeps(array $content): int
    {
        return 300;
    }

    /** Each number is counted only when it's shown. */
    public function data(array $content, Audience $who): array
    {
        $posts = $who->posts();
        $n = [];
        foreach ($content['show'] as $k) {
            $n[$k] = match ($k) {
                'members' => $who->people()->count(),
                'discussions' => (clone $posts)->count(),
                'replies' => DB::table('replies')->whereNull('hidden_at')->where('created_at', '>=', now()->subWeek())->whereIn('post_id', (clone $posts)->select('posts.id')->toBase())->count(),
                'groups' => $who->groups()->count(),
                'online' => app(Sidebar::class)->online()['count'],
                default => self::firstAnswer($posts),
            };
        }

        return ['numbers' => $n];
    }

    /**
     * Minutes until half of the last hundred answered discussions had their first answer; null with fewer than five.
     *
     * @param  Builder<Post>  $posts
     */
    private static function firstAnswer(Builder $posts): ?int
    {
        $asked = (clone $posts)->reorder()->where('replies_count', '>', 0)->where('created_at', '>=', now()->subDays(60))->orderByDesc('id')->limit(100)->pluck('created_at', 'id');
        $first = DB::table('replies')->whereNull('hidden_at')->whereIn('post_id', $asked->keys()->all())->groupBy('post_id')->selectRaw('post_id, min(created_at) as at')->pluck('at', 'post_id');
        $waits = $first->map(fn ($at, $id): int => (int) max(1, Carbon::parse($asked[$id])->diffInMinutes(Carbon::parse($at))))->sort()->values();

        return $waits->count() < 5 ? null : $waits[intdiv($waits->count(), 2)];
    }
}
