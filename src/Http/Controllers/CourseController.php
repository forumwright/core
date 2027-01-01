<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Content\RichText;
use Forumwright\Courses\Courses;
use Forumwright\Courses\Video;
use Forumwright\Door\Door;
use Forumwright\Errors\NotHere;
use Forumwright\Forum\PostAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Posting;
use Forumwright\Http\Controllers\Concerns\ShowsThreads;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\Course;
use Forumwright\Models\CourseEnrollment;
use Forumwright\Models\CourseFile;
use Forumwright\Models\CourseLesson;
use Forumwright\Models\CourseModule;
use Forumwright\Models\CourseProgress;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Moderation\BotTrap;
use Forumwright\Support\Drafts;
use Forumwright\View\Names;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Courses for students: the list, a course's page, the lesson player, files, video, progress and lesson questions. */
final class CourseController
{
    use ShowsThreads;

    public function index(Request $request, Courses $courses): View
    {
        $viewer = $this->viewer($request);
        $list = $courses->listed($viewer)->with('creator:id,handle,display_name,avatar_path')
            ->orderByDesc('published_at')->orderByDesc('id')->limit(60)->get();
        // Their own progress on every course listed, in two queries.
        $mine = $viewer ? CourseEnrollment::query()->where('user_id', $viewer->id)->whereIn('course_id', $list->pluck('id')->all())->get()->keyBy('course_id') : collect();
        $done = $viewer && $mine->isNotEmpty() ? CourseProgress::query()->where('user_id', $viewer->id)->whereNotNull('completed_at')
            ->whereIn('course_id', $mine->keys()->all())->selectRaw('course_id, count(*) as n')->groupBy('course_id')->pluck('n', 'course_id') : collect();
        $drafts = $viewer ? Course::query()->where('status', Course::DRAFT)->whereIn('group_id', GroupMember::query()->select('group_id')
            ->where('user_id', $viewer->id)->where('state', 'active')->whereIn('role', ['owner', 'moderator']))->orderByDesc('id')->get() : collect();

        return view('forumwright::courses.index', [
            'courses' => $list, 'mine' => $mine, 'done' => $done, 'drafts' => $drafts, 'viewer' => $viewer, 'canCreate' => $courses->canCreate($viewer),
        ]);
    }

    public function show(Request $request, Course $course, Courses $courses): View
    {
        $viewer = $this->viewer($request);
        $enrollment = $courses->enrollment($viewer, $course);
        abort_unless($courses->canSee($viewer, $course, $enrollment), 404);
        $editor = $courses->canEdit($viewer, $course);
        $access = $courses->hasAccess($viewer, $course, $enrollment);
        $outline = $courses->outline($viewer, $course, $enrollment, $editor);
        if ($viewer && $access) {
            $courses->finish($viewer, $course, $enrollment, $outline);
        }
        $resume = $enrollment?->last_lesson_id ? $outline['modules']->flatMap->lessons->firstWhere('id', $enrollment->last_lesson_id) : null;

        $instructors = $this->instructors($course);
        $removed = ! $access && $courses->wasRemoved($enrollment);
        // Who they can ask: the first who runs the course and takes messages from them.
        $ask = $removed && $viewer?->hasVerifiedEmail() ? $instructors->first(fn (User $u) => app(Messenger::class)->whyNot($viewer, User::query()->findOrFail($u->id)) === null) : null;

        return view('forumwright::courses.show', [
            'removed' => $removed, 'ask' => $ask,
            'course' => $course, 'viewer' => $viewer, 'editor' => $editor, 'enrollment' => $enrollment, 'access' => $access,
            'outline' => $outline, 'resume' => $resume ?? $outline['next'], 'canEnroll' => ! $access && $courses->canEnroll($viewer, $course, $enrollment), 'sellable' => Courses::canSell(),
            'instructors' => $instructors, 'talk' => $access || $editor ? $this->recentQuestions($viewer, $course, $outline, $editor) : collect(),
            'stats' => $viewer && $enrollment ? $this->stats($viewer, $course) : ['watched' => '0', 'streak' => 0],
            // A stranger isn't told what groups there are.
            'accessGroup' => $course->access_group_id && ! app(Door::class)->outside() ? $course->accessGroup()->first() : null,
        ]);
    }

    public function lesson(Request $request, Course $course, string $lesson, Courses $courses, PostAccess $posts): View|RedirectResponse
    {
        $viewer = $this->viewer($request);
        $enrollment = $courses->enrollment($viewer, $course);
        abort_unless($courses->canSee($viewer, $course, $enrollment), 404);
        $l = CourseLesson::query()->where('course_id', $course->id)->findOrFail((int) strtok($lesson, '-'));
        $editor = $courses->canEdit($viewer, $course);
        abort_unless($l->isPublished() || $editor, 404); // before its address, which has the title
        if ($lesson !== $l->id.'-'.$l->slug()) {
            return redirect()->to($l->url($course), 301);
        }
        $access = $courses->hasAccess($viewer, $course, $enrollment);
        $outline = $courses->outline($viewer, $course, $enrollment, $editor);
        if (! $courses->canOpen($viewer, $course, $l, $outline, $access)) {
            return redirect()->to($course->url())->with('status', __($access ? 'forumwright::courses.lesson_locked' : 'forumwright::courses.lesson_needs_access'));
        }
        if ($viewer && $access) {
            $courses->seen($viewer, $course, $l);
            $courses->finish($viewer, $course, $enrollment, $outline);
        }
        // Previous and next among the lessons this student may open, in outline order.
        $flat = $outline['modules']->flatMap(fn ($m) => $m->lessons->filter(fn ($x) => $editor || $x->isPublished())->map(fn ($x) => [$x, $outline['state'][$m->id]['open']]))->values();
        $at = $flat->search(fn ($pair) => $pair[0]->id === $l->id);
        $prev = $at > 0 ? $flat[$at - 1][0] : null;
        $nextPair = $at !== false ? $flat->get($at + 1) : null;
        $thread = $l->post_id ? Post::query()->with(['author:id,handle,display_name,avatar_path,trust_level', 'group'])->find($l->post_id) : null;
        // One a moderator hid, or a group closed to them: its questions aren't there for them on the lesson either, nor how many.
        $closed = $thread !== null && ($access || $editor) && ! $posts->canRead($viewer, $thread);
        $thread = $closed ? null : $thread;
        $threadData = $thread && ($access || $editor)
            ? $this->threadData($request, $thread, $posts, $viewer, $posts->canModerate($viewer, $thread))
            : null;

        return view('forumwright::courses.lesson', [
            'course' => $course, 'lesson' => $l, 'viewer' => $viewer, 'editor' => $editor, 'access' => $access, 'outline' => $outline,
            'done' => isset($outline['done'][$l->id]), 'files' => $l->files()->get(), 'prev' => $prev,
            'next' => $nextPair[0] ?? null, 'nextLocked' => $nextPair !== null && ! $nextPair[1] && ! $nextPair[0]->preview,
            'embed' => $l->video_kind === 'embed' ? Video::embed($l->video_url) : null,
            'thread' => $thread, 'threadData' => $threadData, 'closed' => $closed,
            'instructorIds' => $threadData ? $this->instructors($course)->pluck('id')->map(fn ($id) => (int) $id)->all() : [],
        ]);
    }

    public function enroll(Request $request, Course $course, Courses $courses): RedirectResponse
    {
        $me = $this->signedIn($request);
        if (! $courses->canEnroll($me, $course)) {
            $courses->canSee($me, $course) ?: NotHere::say(Course::class, $course->slug);
            abort(403);
        }
        try {
            $courses->enroll($me, $course, $course->access === Course::OPEN ? 'open' : 'group');
        } catch (ValidationException) {
            return redirect()->to($course->url())->with('status', __('forumwright::courses.kept_out_you'));
        }
        $first = $courses->outline($me, $course, $courses->enrollment($me, $course))['next'];

        return redirect()->to($first ? $first->url($course) : $course->url())->with('status', __('forumwright::courses.enrolled'));
    }

    public function complete(Request $request, Course $course, CourseLesson $lesson, Courses $courses): RedirectResponse|JsonResponse
    {
        $me = $this->signedIn($request);
        $this->studies($me, $course, $lesson, $courses);
        $percent = $courses->complete($me, $course, $lesson, $request->boolean('done', true), self::zone($request));
        if ($request->expectsJson()) {
            return response()->json(['done' => $request->boolean('done', true), 'percent' => $percent, 'finished' => $courses->finishedUrl]);
        }
        if ($courses->finishedUrl !== null) {
            return redirect()->to($courses->finishedUrl);
        }
        // Done: straight on to the next lesson, unless they unticked it.
        $next = $request->boolean('done', true) && $request->filled('next') ? CourseLesson::query()->where('course_id', $course->id)->find($request->integer('next')) : null;
        $next = $next?->isPublished() || $courses->canEdit($me, $course) ? $next : null;

        return redirect()->to($next ? $next->url($course) : $lesson->url($course));
    }

    /** The time zone their browser gave, unchecked. */
    private static function zone(Request $request): ?string
    {
        return is_string($zone = $request->input('zone')) ? $zone : null;
    }

    public function watched(Request $request, Course $course, CourseLesson $lesson, Courses $courses): JsonResponse
    {
        $me = $this->signedIn($request);
        $this->studies($me, $course, $lesson, $courses);
        $done = $courses->watched($me, $course, $lesson, max(0, min(86400, $request->integer('seconds'))), self::zone($request));

        return response()->json(['done' => $done, 'finished' => $courses->finishedUrl]);
    }

    /** The first question on a lesson makes its thread; later ones are replies in it, like any thread. */
    public function ask(Request $request, Course $course, CourseLesson $lesson, Courses $courses, Posting $posting): RedirectResponse
    {
        $me = $this->signedIn($request);
        $this->studies($me, $course, $lesson, $courses);
        $data = $request->validate(['body' => ['required', 'string', 'max:'.(Posting::MAX_BODY * 2)], 'quote' => ['nullable', 'string', 'max:4000']]);
        if (! BotTrap::passes($request->input('website'), $request->input('fw_t'))) {
            return back()->withErrors(['body' => __('forumwright::auth.try_again')])->withInput();
        }
        if (Drafts::has($request->input('fw_draft'))) {
            return redirect()->to($lesson->url($course)); // sent twice: the answer to the first one got lost
        }
        $thread = $courses->thread($course, $lesson);
        try {
            $reply = $posting->reply($me, $thread, empty($data['quote']) ? $data['body'] : RichText::quoting($data['quote'], $data['body']), null);
        } catch (AuthorizationException $e) {
            return back()->withErrors(['body' => $e->getMessage() ?: __('forumwright::groups.cannot_post')])->withInput();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        Drafts::arrived($request->input('fw_draft'));

        return redirect()->to($lesson->url($course).'#r'.$reply->id);
    }

    /** An uploaded lesson video, for whoever may open the lesson. Range requests work (seeking). */
    public function video(Request $request, Course $course, CourseLesson $lesson, Courses $courses): BinaryFileResponse
    {
        $viewer = $this->viewer($request);
        abort_unless($lesson->course_id === $course->id && $lesson->video_kind === 'upload' && $lesson->video_path, 404);
        $enrollment = $courses->enrollment($viewer, $course);
        abort_unless($courses->canSee($viewer, $course, $enrollment), 404); // a free preview too: the course is closed
        $access = $courses->hasAccess($viewer, $course, $enrollment);
        abort_unless($courses->canOpen($viewer, $course, $lesson, $courses->outline($viewer, $course, $enrollment, $courses->canEdit($viewer, $course)), $access), 404);
        abort_unless(Storage::disk('local')->exists($lesson->video_path), 404);

        return response()->file(Storage::disk('local')->path($lesson->video_path), [
            'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline',
        ]);
    }

    /** A lesson's file: always a download (never shown inline), counted. */
    public function file(Request $request, Course $course, CourseFile $file, Courses $courses): StreamedResponse
    {
        $viewer = $this->viewer($request);
        $lesson = $file->lesson()->firstOrFail();
        abort_unless($lesson->course_id === $course->id, 404);
        $enrollment = $courses->enrollment($viewer, $course);
        abort_unless($courses->canSee($viewer, $course, $enrollment), 404);
        $access = $courses->hasAccess($viewer, $course, $enrollment);
        abort_unless($courses->canOpen($viewer, $course, $lesson, $courses->outline($viewer, $course, $enrollment, $courses->canEdit($viewer, $course)), $access), 404);
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        $file->increment('downloads');

        return Storage::disk('local')->download($file->path, $file->name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Time watched and the run of days in a row with a finished lesson (today or yesterday counts as still going).
     *
     * @return array{watched: string, streak: int}
     */
    private function stats(User $user, Course $course): array
    {
        $rows = CourseProgress::query()->where('course_id', $course->id)->where('user_id', $user->id)->get(['completed_at', 'watched_seconds']);
        $seconds = (int) $rows->sum('watched_seconds');
        $days = $rows->pluck('completed_at')->filter()->map(fn ($d) => $d->toDateString())->unique()->flip();
        $streak = 0;
        $day = now()->startOfDay();
        if (! isset($days[$day->toDateString()])) {
            $day = $day->subDay();
        }
        while (isset($days[$day->toDateString()])) {
            $streak++;
            $day = $day->subDay();
        }
        $m = intdiv($seconds, 60);

        return ['watched' => $m >= 60 ? intdiv($m, 60).' h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) : $m.' min', 'streak' => $streak];
    }

    /** @return Collection<int, User> */
    private function instructors(Course $course): Collection
    {
        if (! $course->group_id) {
            return collect();
        }

        return User::query()->whereIn('id', GroupMember::query()->select('user_id')->where('group_id', $course->group_id)
            ->where('state', 'active')->whereIn('role', ['owner', 'moderator']))->limit(6)->get(['id', 'handle', 'display_name', 'avatar_path']);
    }

    /**
     * The latest questions across the lessons they may open now, as each lesson shows them.
     *
     * @param  array{modules: Collection<int, CourseModule>, state: array<int, array{open: bool}>}  $outline
     * @return Collection<int, Reply>
     */
    private function recentQuestions(?User $viewer, Course $course, array $outline, bool $editor): Collection
    {
        $group = $course->group;
        if ($group === null || ! app(GroupAccess::class)->canView($viewer, $group)) {
            return collect();
        }
        $open = $outline['modules']->filter(fn (CourseModule $m): bool => $editor || $outline['state'][$m->id]['open'])->flatMap->lessons->whereNotNull('post_id');
        $threads = $open->isEmpty() ? collect() : Post::query()->whereIn('id', $open->pluck('post_id')->all())
            ->when(! app(GroupAccess::class)->canModerate($viewer, $group), fn ($q) => $q->where(fn ($q) => $q->whereNull('hidden_at')->orWhere('hidden_reason', 'deleted by author')))
            ->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => (string) $open->firstWhere('post_id', $id)?->title]);
        if ($threads->isEmpty()) {
            return collect();
        }

        $lately = Reply::query()->whereIn('post_id', $threads->keys()->all())->whereNull('hidden_at')->orderByDesc('created_at')->orderByDesc('id')->limit(3)
            ->with('author:id,handle,display_name,avatar_path,trust_level')->get()->each(fn ($r) => $r->setAttribute('lesson_title', $threads[$r->post_id] ?? ''));
        app(Names::class)->expect($lately->pluck('author'));

        return $lately;
    }

    /** A lesson they study: one of this course, and out already unless they edit it. */
    private function studies(User $me, Course $course, CourseLesson $lesson, Courses $courses): void
    {
        abort_unless($lesson->course_id === $course->id && ($lesson->isPublished() || $courses->canEdit($me, $course)), 404);
        abort_unless($courses->hasAccess($me, $course), $courses->canSee($me, $course) ? 403 : 404); // one that isn't out answers like one that never was
        abort_unless($courses->opens($me, $course, $lesson), 403); // in a module that unlocks later: not ahead of its time
    }

    private function viewer(Request $request): ?User
    {
        return $request->user() instanceof User ? $request->user() : null;
    }

    private function signedIn(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 401);

        return $u;
    }
}
