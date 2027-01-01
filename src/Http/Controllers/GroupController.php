<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Courses\Courses;
use Forumwright\Errors\NotHere;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Invites;
use Forumwright\Groups\JoinGates;
use Forumwright\Groups\Tabs;
use Forumwright\Members\Mutes;
use Forumwright\Models\Course;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Reactions\Reactions;
use Forumwright\Settings\Settings;
use Forumwright\View\Names;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

final class GroupController extends Controller
{
    private const PER_PAGE = 20;

    /** Find groups: a featured one on top, then every group the viewer can see, filtered and searchable. */
    public function index(Request $request, GroupAccess $access): View
    {
        $viewer = $request->user();
        $term = trim((string) $request->query('q', ''));
        $category = (string) $request->query('topic', '');
        $mine = $request->query('topic') === 'mine' && $viewer instanceof User;

        $query = $access->readable($viewer instanceof User ? $viewer : null, Group::query()->whereNull('course_id'))->orderByDesc('members_count')->orderBy('id');
        if ($term !== '') {
            $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $query->where(fn ($q) => $q->whereLike('name', $like)->orWhereLike('category', $like));
        }
        if ($mine) {
            $query->whereIn('id', GroupMember::query()->select('group_id')->where('user_id', $viewer->id)->where('state', 'active'));
        } elseif ($category !== '') {
            $query->where('category', $category);
        }
        $groups = $query->limit(60)->get();
        $access->preload($viewer instanceof User ? $viewer : null, $groups);

        // The group an admin featured (Group settings), else the busiest public group of the last week.
        $picked = (int) app(Settings::class)->get('groups.featured', 0);
        $featuredId = $picked && $groups->contains(fn (Group $g) => $g->id === $picked && $g->visibility === Group::PUBLIC) ? $picked : Post::query()->where('created_at', '>=', now()->subWeek())->whereNull('hidden_at')
            ->whereIn('group_id', Group::query()->select('id')->where('visibility', Group::PUBLIC))
            ->groupBy('group_id')->orderByRaw('count(*) desc')->value('group_id');
        $featured = $term === '' && $category === '' && $featuredId ? $groups->firstWhere('id', $featuredId) : null;

        $today = DB::table('posts')->where('created_at', '>=', now()->startOfDay())->whereIn('group_id', $groups->pluck('id')->all())
            ->groupBy('group_id')->selectRaw('group_id, count(*) as n')->pluck('n', 'group_id');
        $week = DB::table('group_members')->where('state', 'active')->where('created_at', '>=', now()->subWeek())->whereIn('group_id', $groups->pluck('id')->all())
            ->groupBy('group_id')->selectRaw('group_id, count(*) as n')->pluck('n', 'group_id');

        return view('forumwright::groups.index', [
            'groups' => $groups, 'featured' => $featured, 'today' => $today, 'week' => $week,
            'term' => $term, 'topic' => $mine ? 'mine' : $category,
            'topics' => $access->readable($viewer instanceof User ? $viewer : null, Group::query()->whereNull('course_id'))->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'totalMembers' => (int) DB::table('group_members')->where('state', 'active')->whereIn('group_id', Group::query()->select('id')->whereNull('course_id'))->distinct()->count('user_id'),
            'canCreate' => $viewer instanceof User && $viewer->can('group.create'),
            'access' => $access, 'viewer' => $viewer,
        ]);
    }

    public function show(Request $request, Group $group, GroupAccess $access): View|RedirectResponse
    {
        // One they aren't to know of is like one that doesn't exist, for everybody but those it's for.
        abort_unless($access->mayRead($request->user() instanceof User ? $request->user() : null, $group), 404);
        // A course's own group has no page of its own: it is the course.
        $viewer = $request->user() instanceof User ? $request->user() : null;
        if ($group->course_id !== null) {
            $course = Course::query()->findOrFail($group->course_id); // none: the course is being deleted
            app(Courses::class)->canSee($viewer, $course) ?: NotHere::say(Group::class, $group->slug); // its address has the course's name in it

            return redirect()->to($course->url());
        }
        $canView = $access->canView($viewer, $group);
        $added = $canView ? app(Tabs::class)->for($group, $viewer) : []; // from extensions; somebody outside doesn't learn that they exist
        $tab = in_array($request->query('tab'), [...Tabs::OWN, ...array_keys($added)], true) ? (string) $request->query('tab') : 'posts';
        $canModerate = $access->canModerate($viewer, $group);
        if ($tab === 'manage' && ! $canModerate) {
            $tab = 'posts';
        }
        $data = [
            'group' => $group, 'tab' => $tab, 'added' => $added, 'viewer' => $viewer, 'canView' => $canView, 'open' => $access->canView(null, $group), 'canModerate' => $canModerate,
            'canManage' => $access->canManage($viewer, $group), 'membership' => $access->membership($viewer, $group),
            'canPost' => $access->canPost($viewer, $group),
            'moderators' => GroupMember::query()->where('group_id', $group->id)->where('state', 'active')->whereIn('role', [GroupMember::OWNER, GroupMember::MODERATOR])
                ->with('user:id,handle,display_name,avatar_path')->orderByRaw("case when role = 'owner' then 0 else 1 end")->limit(10)->get(),
        ];

        // Somebody invited them by name: the group's own page is the invitation. Of a private group it's all they see.
        $invite = $viewer !== null && $data['membership']?->state !== 'active' && $data['membership']?->state !== GroupMember::BLOCKED && $access->mayRead($viewer, $group) ? app(Invites::class)->open($viewer, $group) : null;
        if ($invite !== null && ! $canView) {
            return view('forumwright::groups.invitation', ['group' => $group, 'viewer' => $viewer, 'invite' => $invite, 'code' => null, 'signUps' => true, 'pay' => app(JoinGates::class)->label($group)]);
        }
        $data += ['invite' => $invite, 'mayInvite' => app(Invites::class)->mayInvite($viewer, $group)];

        if ($canView && $tab === 'posts') {
            $sort = in_array($request->query('sort'), ['hot', 'new', 'top'], true) ? (string) $request->query('sort') : 'hot';
            $posts = Post::query()->where('group_id', $group->id)
                ->when(! $canModerate, fn ($q) => $q->whereNull('hidden_at'))
                ->tap(fn ($q) => app(Mutes::class)->hidePosts($q, $viewer, places: false))
                ->when($sort === 'top', fn ($q) => $q->where('created_at', '>=', now()->subWeek()))
                ->orderByDesc('pinned')
                ->when($sort === 'hot', fn ($q) => $q->orderByDesc('hot_rank'))
                ->when($sort === 'top', fn ($q) => $q->orderByDesc('score'))
                ->when($sort === 'new', fn ($q) => $q->orderByDesc('created_at'))
                ->orderByDesc('id')
                ->with(['author:id,handle,display_name,avatar_path,trust_level', 'images'])
                ->paginate(self::PER_PAGE)->withQueryString();
            // Every card links to its post: give each the group already loaded (no query per card).
            $posts->getCollection()->each(fn (Post $p) => $p->setRelation('group', $group));
            app(Reactions::class)->prime($viewer, $posts->items());
            $data += ['posts' => $posts, 'sort' => $sort, 'voted' => $this->voted($viewer, 'post', $posts->pluck('id')->all())];
        }
        if ($canView && $tab === 'members') {
            $data['members'] = GroupMember::query()->where('group_id', $group->id)->where('state', 'active')
                ->with(['user:id,handle,display_name,avatar_path,bio', ...($canModerate ? ['host:id,display_name'] : [])])
                ->orderByRaw("case role when 'owner' then 0 when 'moderator' then 1 else 2 end")->orderByDesc('id')
                ->cursorPaginate(40)->withQueryString();
        }

        app(Names::class)->expect([...$data['moderators']->pluck('user'), ...(isset($posts) ? $posts->pluck('author') : []), ...(isset($data['members']) ? $data['members']->pluck('user') : [])]);

        return view('forumwright::groups.show', $data);
    }

    /**
     * Which of these the viewer upvoted: one query for the whole list.
     *
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    public static function voted(?User $viewer, string $type, array $ids): array
    {
        if ($viewer === null || $ids === []) {
            return [];
        }

        $voted = [];
        foreach (DB::table('votes')->where('user_id', $viewer->id)->where('subject_type', $type)->whereIn('subject_id', $ids)->pluck('subject_id') as $id) {
            $voted[(int) $id] = true;
        }

        return $voted;
    }
}
