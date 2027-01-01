<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\NotYet;
use Forumwright\Helper\Setup;
use Forumwright\Members\Blocks;
use Forumwright\Members\Connections;
use Forumwright\Members\Follows;
use Forumwright\Members\Handle;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\Course;
use Forumwright\Models\CourseEnrollment;
use Forumwright\Models\User;
use Forumwright\Profiles\Dossiers;
use Forumwright\Profiles\Timeline;
use Forumwright\View\Names;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Profile pages are plain Blade (fast, guest-cacheable, readable without JS); only the follow button is Livewire. */
final class ProfileController extends Controller
{
    private const PER_PAGE = 30;

    public function show(Request $request, string $handle, Follows $follows, Dossiers $dossiers): View|RedirectResponse
    {
        $user = $this->find($handle);
        if ($handle !== $user->handle) {
            return redirect()->route('forumwright.profile', $user->handle, 301);
        }
        $viewer = $request->user();
        $access = app(AccessResolver::class);
        $blocks = app(Blocks::class);
        $blocked = $viewer instanceof User && ! $viewer->is($user) && $blocks->between($viewer, $user);

        // "Followed by people you know": who the viewer follows that also follows this member.
        $mutual = collect();
        $mutualCount = 0;
        if ($viewer instanceof User && ! $viewer->is($user)) {
            $base = DB::table('follows as mine')
                ->join('follows as theirs', 'theirs.follower_id', '=', 'mine.followee_id')
                ->where('mine.follower_id', $viewer->id)->where('theirs.followee_id', $user->id);
            $mutualCount = (clone $base)->count();
            $ids = (clone $base)->orderByDesc('theirs.id')->limit(3)->pluck('mine.followee_id')->all();
            $mutual = User::query()->whereIn('id', $ids)->get(['id', 'handle', 'display_name', 'avatar_path']);
        }
        $lastSeen = $user->last_seen_at?->getTimestamp(); // kept by TouchLastSeen, whatever the session store

        // Connections: what labels they have (a tab each), the ones the viewer shares, and the viewer's own link to them.
        $connections = app(Connections::class);
        $connect = $connections->enabled();
        $labelCounts = $connect ? $connections->counts($user) : [];
        $shared = $connect && $viewer instanceof User && ! $viewer->is($user) ? $connections->mutual($viewer, $user) : ['count' => 0, 'people' => collect()];

        // The professional profile: only what this viewer may see is read (three queries); blocked people see none.
        $dossier = $dossiers->enabled() && ! $blocked ? $dossiers->forViewer($user, $viewer instanceof User ? $viewer : null) : null;

        // Courses they finished (published ones only): the profile's badge for completing a course.
        $finished = Course::query()->where('status', 'published')
            ->whereIn('id', CourseEnrollment::query()->select('course_id')->where('user_id', $user->id)->whereNotNull('completed_at')->whereNull('ended_at'))
            ->orderBy('title')->limit(12)->get(['id', 'slug', 'title', 'color']);

        // What they've been doing: only what this viewer may open; nothing between people who blocked each other.
        $show = in_array($request->query('show'), Timeline::SHOWS, true) ? (string) $request->query('show') : 'all';
        $before = is_string($request->query('before')) ? $request->query('before') : null;

        return view('forumwright::profile.show', [
            'show' => $show,
            'paged' => $before !== null,
            'activity' => $blocked ? ['items' => [], 'next' => null] : app(Timeline::class)->for($user, $viewer instanceof User ? $viewer : null, $show, $before),
            'finishedCourses' => $finished,
            'dossier' => $dossier,
            'canEditDossier' => $dossier !== null && $dossiers->canEdit($viewer instanceof User ? $viewer : null, $user),
            // Roles marked "show on profile"; never "Needs approval" or "Guests".
            'roles' => $access->rolesFor($user)->filter(fn ($r) => $r->show_on_profile && ! in_array($r->auto, ['pending', 'guest'], true))->values(),
            // Only for members who show it (staff still see last active in the console).
            'online' => $connections->seesOnline($viewer instanceof User ? $viewer : null, $user) && $lastSeen !== null && (int) $lastSeen > now()->subMinutes(5)->getTimestamp(),
            'connect' => $connect,
            'canConnect' => $connect && ! $blocked && ! app(Setup::class)->is($user) && $connections->askable()->isNotEmpty()
                && (! $viewer instanceof User || $viewer->is($user) || $connections->whyNot($viewer, $user) === null || $connections->between($viewer, $user) !== null),
            'labelTabs' => $connections->pairLabels()->filter(fn ($l) => ($labelCounts[$l->id] ?? 0) > 0)->map(fn ($l) => ['label' => $l, 'n' => $labelCounts[$l->id]])->values(),
            'connectionTotal' => array_sum($labelCounts),
            'memberLabels' => $connect ? $connections->memberLabels($user) : collect(),
            'sharedConnections' => $shared,
            'blocked' => $blocked,
            'iBlocked' => $viewer instanceof User && ! $viewer->is($user) && $blocks->hasBlocked($viewer, $user),
            'mutual' => $mutual,
            'mutualCount' => $mutualCount,
            'user' => $user,
            'helper' => $helper = app(Setup::class)->is($user),
            'isSelf' => $viewer instanceof User && $viewer->is($user),
            'viewerFollows' => $viewer instanceof User && ! $viewer->is($user) && $follows->isFollowing($viewer, $user),
            // Guests see Follow (it sends them to sign in); members see it only when a role allows it.
            'canFollow' => (! $viewer instanceof User || $viewer->can('member.follow')) && ! $blocked && ! $helper,
            'canMessage' => $viewer instanceof User && $viewer->hasVerifiedEmail() && app(Messenger::class)->whyNot(app(NotYet::class)->soon($viewer, 'message.send'), $user) === null, // new members meet the button, too: behind it stands when it opens for them
        ]);
    }

    public function followers(Request $request, string $handle): View|RedirectResponse
    {
        return $this->list($request, $handle, 'followers');
    }

    public function following(Request $request, string $handle): View|RedirectResponse
    {
        return $this->list($request, $handle, 'following');
    }

    /** Their connections, all or one label's ("Friends", "Colleagues"), newest first. */
    public function connections(Request $request, string $handle, Connections $connections, ?string $label = null): View|RedirectResponse
    {
        $user = $this->find($handle);
        abort_unless($connections->enabled(), 404);
        $this->notBlocked($request, $user);
        $picked = $label === null ? null : $connections->pairLabels()->firstWhere('key', $label);
        abort_if($label !== null && $picked === null, 404);
        if ($handle !== $user->handle) {
            return redirect()->route('forumwright.profile.connections', array_filter([$user->handle, $label]), 301);
        }
        $counts = $connections->counts($user);
        $people = $connections->people($user, $picked)->cursorPaginate(self::PER_PAGE, ['*'], 'cursor')->withQueryString();
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $people->getCollection()->each(fn (User $p) => $p->setAttribute('online_now', $connections->seesOnline($viewer, $p) && $p->last_seen_at !== null && $p->last_seen_at->gt(now()->subMinutes(5))));

        app(Names::class)->expect($people->items());

        return view('forumwright::profile.connections', ['user' => $user, 'people' => $people, 'picked' => $picked, 'labels' => $connections->labels(),
            'tabs' => $connections->pairLabels()->filter(fn ($l) => ($counts[$l->id] ?? 0) > 0)->map(fn ($l) => ['label' => $l, 'n' => $counts[$l->id]])->values(),
            'total' => array_sum($counts), 'isSelf' => $viewer?->is($user) ?? false]);
    }

    private function list(Request $request, string $handle, string $which): View|RedirectResponse
    {
        $user = $this->find($handle);
        $this->notBlocked($request, $user);
        if ($handle !== $user->handle) {
            return redirect()->route("forumwright.profile.{$which}", $user->handle, 301);
        }
        // Keyset pagination on the follows row id, newest first: page 5000 costs what page 1 costs.
        $people = $user->{$which}()
            ->select(['users.id', 'users.handle', 'users.display_name', 'users.avatar_path', 'users.bio', 'users.followers_count'])
            ->whereNull('users.suspended_at')->whereNull('users.anonymized_at')->whereNull('users.awaiting_approval_at')
            ->orderByDesc('follows.id')
            ->cursorPaginate(self::PER_PAGE, ['*'], 'cursor')
            ->withQueryString();

        app(Names::class)->expect($people->items());

        return view('forumwright::profile.list', ['user' => $user, 'which' => $which, 'people' => $people]);
    }

    /** The lists on a profile go by the same rule as the activity on it: not for somebody they blocked, or who blocked them. */
    private function notBlocked(Request $request, User $user): void
    {
        $viewer = $request->user();
        abort_if($viewer instanceof User && ! $viewer->is($user) && app(Blocks::class)->between($viewer, $user), 404);
    }

    private function find(string $handle): User
    {
        $user = User::query()->where('handle', Handle::normalize($handle))->first();
        $viewer = request()->user();
        abort_if($user === null || $user->anonymized_at !== null || $user->email_verified_at === null || ! $user->showsTo($viewer instanceof User ? $viewer : null), 404);
        abort_if($user->isSuspended(), 410, __('forumwright::members.suspended_profile'));

        return $user;
    }
}
