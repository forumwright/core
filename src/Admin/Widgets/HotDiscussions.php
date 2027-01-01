<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Access\AccessResolver;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        // What they may read, as everywhere else. Whoever may moderate posts reads private groups and courses too, but not a
        // group that isn't there for them ("See groups and threads" taken away in it), and not one that is being deleted.
        $access = app(AccessResolver::class);
        if ($access->can($me, 'moderate.posts')) {
            $shut = Group::query()->whereIn('id', $access->blockedIn($me, 'forum.view', 'group'))->get()
                ->reject(fn (Group $g) => app(GroupAccess::class)->mayRead($me, $g))->pluck('id')->all();
            $posts = Post::query()->whereNull('hidden_at')->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNotNull('group_id')->whereNotIn('group_id', $shut)->whereNotIn('group_id', DB::table('groups')->select('id')->whereNotNull('deleting_at')))
                ->orWhereIn('main_tag_id', app(TagAccess::class)->visible($me)->keys()->all()));
        } else {
            $posts = app(Visible::class)->for($me, mutes: false)['posts'];
        }

        return $posts->with(['author:id,handle,display_name,avatar_path', 'group:id,slug,name'])
            ->where('last_reply_at', '>=', now()->subDays(14))
            ->orderByDesc('hot_rank')->limit(6)->get();
    }
}
