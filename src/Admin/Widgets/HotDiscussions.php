<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Access\AccessResolver;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Support\Collection;

/** What the community is talking about: the hottest posts and discussions right now, of those this person may read. */
final class HotDiscussions extends Widget
{
    protected static ?int $sort = -2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'forumwright::admin.widgets.hot-discussions';

    /** @return Collection<int, Post> */
    public function hot(): Collection
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        // What they may read, as everywhere else. Whoever may moderate posts reads private groups and courses too.
        $posts = app(AccessResolver::class)->can($me, 'moderate.posts')
            ? Post::query()->whereNull('hidden_at')->where(fn ($q) => $q->whereNotNull('group_id')->orWhereIn('main_tag_id', app(TagAccess::class)->visible($me)->keys()->all()))
            : app(Visible::class)->for($me, mutes: false)['posts'];

        return $posts->with(['author:id,handle,display_name,avatar_path', 'group:id,slug,name'])
            ->where('last_reply_at', '>=', now()->subDays(14))
            ->orderByDesc('hot_rank')->limit(6)->get();
    }
}
