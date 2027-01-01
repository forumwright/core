<?php

namespace Forumwright\Livewire\Courses;

use Forumwright\Access\AuditLog;
use Forumwright\Courses\Courses;
use Forumwright\Import\ImportSource;
use Forumwright\Models\Course;
use Forumwright\Models\CourseEnrollment;
use Forumwright\Models\CourseLesson;
use Forumwright\Models\CourseModule;
use Forumwright\Models\CourseProgress;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * A course's students and how they're doing: totals, where they stop, and each student's access and progress.
 * Every block is one grouped query, whatever the number of students.
 */
#[Layout('forumwright::layouts.app', ['wide' => true])]
final class CourseStudents extends Component
{
    use WithPagination;

    #[Locked]
    public int $courseId;

    public string $q = '';

    public string $give = '';

    public function mount(string $course, Courses $courses): void
    {
        $c = Course::query()->where('slug', $course)->firstOrFail();
        abort_unless($courses->canSee($this->me(), $c), 404); // one that isn't out answers like one that never was
        abort_unless($courses->canEdit($this->me(), $c), 403);
        $this->courseId = $c->id;
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    /** Give someone the course by handle (an owner's gift: no payment). */
    public function giveAccess(Courses $courses): void
    {
        $this->validate(['give' => ['required', 'string', 'max:40']]);
        $c = $this->places();
        // The same people the dialog for inviting finds: here, confirmed, let in, and not suspended. Nobody else is named or let in.
        $user = User::query()->active()->people()->fromHere()->arrived()->where('handle', ltrim(trim($this->give), '@'))->first();
        if ($user === null) {
            $this->addError('give', __('forumwright::courses.no_such_member'));

            return;
        }
        if ($courses->wasRemoved($courses->enrollment($user, $c))) {
            $courses->letBack($this->me(), $c, $user);
            $this->give = '';
            session()->flash('saved', __('forumwright::courses.access_given', ['name' => $user->display_name]));

            return;
        }
        $courses->enroll($user, $c, 'owner');
        app(AuditLog::class)->record($this->me(), 'course.access_given', 'course', $this->courseId, ['user' => $user->id]);
        $this->give = '';
        session()->flash('saved', __('forumwright::courses.access_given', ['name' => $user->display_name]));
    }

    /** Everyone an import brought in (Skool's members, say) gets the course, as "imported": no payment. */
    public function grantImported(string $source, Courses $courses): void
    {
        abort_unless(array_key_exists($source, ImportSource::SOURCES), 404);
        $c = $this->places();
        $n = 0;
        User::query()->whereIn('id', DB::table('import_map')->select('target_id')->where('source', $source)->where('kind', 'user'))
            ->whereNotIn('id', $this->settled($c))
            ->whereNotIn('id', GroupMember::query()->select('user_id')->where('group_id', $c->group_id)->where('state', GroupMember::BLOCKED))
            ->orderBy('id')->limit(5000)->get()->each(function (User $u) use ($courses, $c, &$n) {
                $courses->enroll($u, $c, 'import');
                $n++;
            });
        app(AuditLog::class)->record($this->me(), 'course.access_imported', 'course', $c->id, ['source' => $source, 'count' => $n]);
        session()->flash('saved', trans_choice('forumwright::courses.imported_granted', $n, ['count' => number_format($n)]));
    }

    public function removeAccess(int $userId, Courses $courses): void
    {
        $user = User::query()->findOrFail($userId);
        $courses->end($user, $this->places(), $this->me());
    }

    public function restoreAccess(int $userId, Courses $courses): void
    {
        $courses->letBack($this->me(), $this->places(), User::query()->findOrFail($userId));
    }

    /**
     * Those who have it, and those who were taken out by hand: nobody comes back in by accident.
     *
     * @return Builder<CourseEnrollment>
     */
    private function settled(Course $c): Builder
    {
        return CourseEnrollment::query()->select('user_id')->where('course_id', $c->id)->where(fn (Builder $q) => $q->whereNull('ended_at')->orWhere('ended_reason', 'owner'));
    }

    public function render(): View
    {
        $c = $this->course();
        $lessons = CourseLesson::query()->where('course_lessons.course_id', $c->id)->where('status', 'published')
            ->join('course_modules', 'course_modules.id', '=', 'course_lessons.module_id')
            ->orderBy('course_modules.position')->orderBy('course_modules.id')->orderBy('course_lessons.position')->orderBy('course_lessons.id')
            ->get(['course_lessons.id', 'course_lessons.title', 'course_lessons.required']);
        $required = $lessons->where('required', true)->pluck('id')->all();
        $active = CourseEnrollment::query()->where('course_id', $c->id)->whereNull('ended_at')->count();
        $finished = CourseEnrollment::query()->where('course_id', $c->id)->whereNull('ended_at')->whereNotNull('completed_at')->count();
        $perLesson = CourseProgress::query()->where('course_id', $c->id)->whereNotNull('completed_at')
            ->whereIn('user_id', CourseEnrollment::query()->select('user_id')->where('course_id', $c->id)->whereNull('ended_at'))
            ->groupBy('lesson_id')->selectRaw('lesson_id, count(*) as n')->pluck('n', 'lesson_id');
        $funnel = $lessons->map(fn ($l) => ['title' => $l->title, 'pct' => $active ? (int) round(100 * (int) ($perLesson[$l->id] ?? 0) / $active) : 0])->values();
        // Where most leave: the biggest drop from one lesson to the next.
        $drop = null;
        foreach ($funnel as $i => $f) {
            if ($i > 0 && ($d = $funnel[$i - 1]['pct'] - $f['pct']) > ($drop['d'] ?? 0)) {
                $drop = ['title' => $funnel[$i - 1]['title'], 'd' => $d];
            }
        }
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->q)).'%';
        $page = CourseEnrollment::query()->where('course_id', $c->id)
            ->when(trim($this->q) !== '', fn ($q) => $q->whereIn('user_id', User::query()->select('id')->where(fn ($w) => $w->whereLike('handle', $like)->orWhereLike('display_name', $like))))
            ->with('user:id,handle,display_name,avatar_path')->orderByRaw('ended_at is not null')->orderByDesc('last_seen_at')->orderByDesc('id')->paginate(30);
        $done = $required === [] ? collect() : CourseProgress::query()->where('course_id', $c->id)->whereNotNull('completed_at')->whereIn('lesson_id', $required)
            ->whereIn('user_id', $page->pluck('user_id')->all())->groupBy('user_id')->selectRaw('user_id, count(*) as n')->pluck('n', 'user_id');

        return view('forumwright::livewire.courses.students', [
            'course' => $c, 'mayGive' => $this->mayGive($c), 'active' => $active, 'finished' => $finished, 'funnel' => $funnel, 'drop' => $drop,
            'page' => $page, 'done' => $done, 'requiredCount' => count($required),
            'week' => CourseEnrollment::query()->where('course_id', $c->id)->whereNull('ended_at')->where('enrolled_at', '>=', now()->subWeek())->count(),
            'modules' => CourseModule::query()->where('course_id', $c->id)->count(),
            // Imports with members not yet in the course: one button each.
            'imports' => DB::table('import_map')->where('kind', 'user')
                ->whereNotIn('target_id', $this->settled($c))
                ->groupBy('source')->selectRaw('source, count(*) as n')->pluck('n', 'source'),
        ])->title(__('forumwright::courses.tab_students').' · '.$c->title);
    }

    /** Asked on every action, not only when the page opened: an instructor who was removed since sees no more names. */
    private function course(): Course
    {
        $c = Course::query()->findOrFail($this->courseId);
        abort_unless(app(Courses::class)->canEdit($this->me(), $c), 403);

        return $c;
    }

    /**
     * Who gets the course and who loses their place. A course that costs something or comes with a group: its owner and
     * the admins, like its price. A free one: its instructors, as everything else here.
     */
    private function places(): Course
    {
        $c = $this->course();
        abort_unless($this->mayGive($c), 403);

        return $c;
    }

    private function mayGive(Course $c): bool
    {
        return $c->access === Course::OPEN || app(Courses::class)->canManage($this->me(), $c);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
