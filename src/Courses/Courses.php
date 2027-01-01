<?php

namespace Forumwright\Courses;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Groups\GroupAccess;
use Forumwright\Members\Zones;
use Forumwright\Models\Course;
use Forumwright\Models\CourseEnrollment;
use Forumwright\Models\CourseLesson;
use Forumwright\Models\CourseModule;
use Forumwright\Models\CourseProgress;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Notifications\Notifier;
use Forumwright\Notifications\TellMember;
use Forumwright\Settings\Settings;
use Forumwright\Support\InTurn;
use Forumwright\Support\Pro;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Courses: who may see, take and edit one, enrolment, the unlock rules and progress.
 *
 * Each course owns a hidden private group (groups.course_id). Enrolment is membership of it, instructors are its
 * owner and moderators, and each lesson's questions are a thread in it: the group machinery (privacy, moderation,
 * mentions, best answers, notifications) carries over untouched, and the group itself never shows anywhere.
 */
final class Courses
{
    public const RESERVED = ['new', 'mine', 'files', 'video', 'lessons'];

    /** Where the last complete() that finished the course wants to take the member (their certificate), or null. */
    public ?string $finishedUrl = null;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AccessResolver $access,
        private readonly GroupAccess $groups,
        private readonly AuditLog $log,
        private readonly Zones $zones,
    ) {}

    /** Selling courses: Forumwright Pro's paid courses, with its Stripe setup. */
    public static function canSell(): bool
    {
        return class_exists('ForumwrightPro\PaidCourses\PaidCourses') && app(Pro::class)->has('paid_courses');
    }

    /** May this member put a price on a course they run? The money goes to the site's own Stripe account, so its owner decides who. */
    public function mayCharge(?User $user): bool
    {
        return $user !== null && self::canSell() && $this->access->can($user, 'payments.charge');
    }

    public function canCreate(?User $user): bool
    {
        return $user !== null && $this->access->can($user, 'course.create');
    }

    /**
     * Instructors (the course group's owner and moderators) and admins. Not whoever may moderate posts: that right is about what
     * people write under a lesson, not about the lessons, the students or who gets the course.
     */
    public function canEdit(?User $user, Course $course): bool
    {
        $group = $this->group($course);

        return $user !== null && $group !== null && ! $group->isGoing()
            && ($this->groups->membership($user, $group)?->isStaff() === true || $this->access->can($user, 'settings.manage'));
    }

    /** Settings, price and removing the course: its owner and admins. */
    public function canManage(?User $user, Course $course): bool
    {
        $group = $this->group($course);

        return $user !== null && $group !== null && $this->groups->canManage($user, $group);
    }

    /** Anyone while it's published. After that its students keep it, bought or free; a draft that was never out is for who runs it. */
    public function canSee(?User $user, Course $course, ?CourseEnrollment $enrollment = null): bool
    {
        return $course->isPublished() || ($course->isClosed() ? $this->hasAccess($user, $course, $enrollment) : $this->canEdit($user, $course));
    }

    /**
     * The courses on the list: published ones, and closed ones this member still has.
     *
     * @return Builder<Course>
     */
    public function listed(?User $user): Builder
    {
        return Course::query()->where(fn (Builder $q) => $q->where('status', Course::PUBLISHED)
            ->when($user !== null, fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q->where('status', '!=', Course::PUBLISHED)->whereNotNull('published_at')
                ->whereIn('id', CourseEnrollment::query()->select('course_id')->where('user_id', $user?->id)->whereNull('ended_at')
                    // The same rule as hasAccess(): one that came with a group lasts as long as the membership.
                    ->where(fn ($e) => $e->where('source', '!=', 'group')->orWhereIn('course_id', Course::query()->select('id')
                        ->whereIn('access_group_id', GroupMember::query()->select('group_id')->where('user_id', $user?->id)->where('state', 'active'))))))));
    }

    public function enrollment(?User $user, Course $course): ?CourseEnrollment
    {
        return $user ? CourseEnrollment::query()->where('course_id', $course->id)->where('user_id', $user->id)->first() : null;
    }

    /** May take the lessons now: an instructor, or an active enrolment that still holds (a group's members keep it while they're members). */
    public function hasAccess(?User $user, Course $course, ?CourseEnrollment $enrollment = null): bool
    {
        if ($user === null) {
            return false;
        }
        if ($this->canEdit($user, $course)) {
            return true;
        }
        $enrollment ??= $this->enrollment($user, $course);
        if ($enrollment === null || ! $enrollment->isActive()) {
            return false;
        }
        if ($enrollment->source === 'group') {
            return $this->inAccessGroup($user, $course);
        }

        return true;
    }

    /** Can start the course themselves, free: an open course, or one included with a group they belong to. */
    public function canEnroll(?User $user, Course $course, ?CourseEnrollment $enrollment = null): bool
    {
        if ($user === null || ! $course->isPublished() || $this->wasRemoved($enrollment ?? $this->enrollment($user, $course))) {
            return false;
        }

        return $course->access === Course::OPEN || $this->inAccessGroup($user, $course);
    }

    /** Someone who runs the course took them out: they don't come back by themselves, free or paid. */
    public function wasRemoved(?CourseEnrollment $enrollment): bool
    {
        return $enrollment !== null && $enrollment->ended_at !== null && $enrollment->ended_reason === 'owner';
    }

    /** Back in, the way they had it before: who bought it is still a buyer. */
    public function letBack(User $me, Course $course, User $user): void
    {
        $e = $this->enrollment($user, $course);
        if ($e === null || $e->ended_at === null) {
            return;
        }
        $this->enroll($user, $course, $e->source === 'group' && ! $this->inAccessGroup($user, $course) ? 'owner' : $e->source);
        $this->log->record($me, 'course.access_restored', 'course', $course->id, ['user' => $user->id]);
        TellMember::dispatch($user->id, 'course', $course->id.':back');
    }

    /** Edits the lessons, sees the students and answers questions. Their own place as a student, if any, stays. */
    public function addInstructor(User $me, Course $course, User $user): void
    {
        $this->instructor($me, $course, $user, true);
    }

    public function removeInstructor(User $me, Course $course, User $user): void
    {
        $this->instructor($me, $course, $user, false);
    }

    private function instructor(User $me, Course $course, User $user, bool $on): void
    {
        if (! $this->canManage($me, $course)) {
            throw new AuthorizationException;
        }
        if ($on && (! $user->hasArrived() || $user->isSuspended() || ! $user->isFromHere())) { // the same people the invite dialog finds
            throw ValidationException::withMessages(['instructor' => __('forumwright::courses.instructor_cant')]);
        }
        $changed = $this->db->transaction(function () use ($course, $user, $on): bool {
            Group::query()->whereKey($course->group_id)->lockForUpdate()->value('id');
            $m = GroupMember::query()->where('group_id', $course->group_id)->where('user_id', $user->id)->first();
            $active = $m?->state === 'active';
            if (($active && $m->role === GroupMember::OWNER) || ($on === ($active && $m->role === GroupMember::MODERATOR))) {
                return false; // the owner, or nothing to change
            }
            if ($on) {
                ($m ?? new GroupMember(['group_id' => $course->group_id, 'user_id' => $user->id]))->forceFill(['role' => GroupMember::MODERATOR, 'state' => 'active'])->save();
            } elseif ($this->enrollment($user, $course)?->isActive()) {
                $m?->forceFill(['role' => GroupMember::MEMBER])->save(); // a student too: that stays
            } else {
                $m?->delete();
            }
            $now = GroupMember::query()->where('group_id', $course->group_id)->where('state', 'active')->count();
            Group::query()->whereKey($course->group_id)->update(['members_count' => $now]);

            return true;
        });
        $this->groups->flush();
        if ($changed) {
            $this->log->record($me, $on ? 'course.instructor_added' : 'course.instructor_removed', 'course', $course->id, ['user' => $user->id]);
            app(Notifier::class)->tell($user->id, 'course', $course->id.($on ? ':teach' : ':teach_no'));
        }
    }

    public function inAccessGroup(User $user, Course $course): bool
    {
        if ($course->access_group_id === null) {
            return false;
        }

        return GroupMember::query()->where('group_id', $course->access_group_id)->where('user_id', $user->id)->where('state', 'active')->exists();
    }

    /** @param array{title: string, pitch?: string|null} $data */
    public function create(User $owner, array $data): Course
    {
        if (! $this->canCreate($owner)) {
            throw new AuthorizationException(__('forumwright::courses.cannot_create'));
        }
        $slug = $this->freeSlug(Course::class, Str::slug(Str::limit($data['title'], 60, '')) ?: 'course', self::RESERVED);

        return $this->db->transaction(function () use ($owner, $data, $slug) {
            $course = Course::query()->create(['title' => $data['title'], 'slug' => $slug, 'pitch' => $data['pitch'] ?? null, 'created_by' => $owner->id, 'status' => Course::DRAFT]);
            $group = new Group;
            $group->forceFill([
                'slug' => $this->freeSlug(Group::class, 'course-'.$slug, []), 'name' => $course->title, 'color' => $course->color,
                'visibility' => Group::PRIVATE, 'created_by' => $owner->id, 'course_id' => $course->id, 'members_count' => 1,
            ])->save();
            GroupMember::query()->create(['group_id' => $group->id, 'user_id' => $owner->id, 'role' => GroupMember::OWNER, 'state' => 'active']);
            $course->forceFill(['group_id' => $group->id])->save();
            $module = CourseModule::query()->create(['course_id' => $course->id, 'title' => __('forumwright::courses.first_module'), 'position' => 0]);
            CourseLesson::query()->create(['course_id' => $course->id, 'module_id' => $module->id, 'title' => __('forumwright::courses.first_lesson'), 'position' => 0, 'status' => 'draft']);
            $this->log->record($owner, 'course.create', 'course', $course->id, ['title' => $course->title]);

            return $course;
        });
    }

    public function publish(User $user, Course $course, bool $on): void
    {
        if (! $this->canEdit($user, $course)) {
            throw new AuthorizationException;
        }
        $course->forceFill(['status' => $on ? Course::PUBLISHED : Course::DRAFT, 'published_at' => $on ? ($course->published_at ?? now()) : $course->published_at])->save();
        $this->recount($course);
        $this->remember();
        $this->log->record($user, $on ? 'course.publish' : 'course.unpublish', 'course', $course->id);
    }

    /** What the header's Courses link goes by. */
    public function remember(): void
    {
        app(Settings::class)->set('courses.any_published', Course::query()->where('status', Course::PUBLISHED)->exists());
        app(Settings::class)->set('courses.any_closed', Course::query()->where('status', '!=', Course::PUBLISHED)->whereNotNull('published_at')->where('students_count', '>', 0)->exists());
    }

    /** Lesson count and total length, from published lessons. */
    public function recount(Course $course): void
    {
        $row = CourseLesson::query()->where('course_id', $course->id)->where('status', 'published')
            ->selectRaw('count(*) as n, coalesce(sum(minutes), 0) as m')->first();
        $course->forceFill(['lessons_count' => (int) ($row->n ?? 0), 'minutes_total' => (int) ($row->m ?? 0)])->save();
        if ($course->group_id) {
            Group::query()->whereKey($course->group_id)->update(['name' => $course->title]);
        }
    }

    /** Whoever starts or loses it goes one after the other. The group first, as everywhere. */
    private function hold(Course $course): void
    {
        InTurn::hold('groups', $course->group_id);
        InTurn::hold('courses', $course->id);
    }

    /**
     * Start the course (or come back to it after it ended). $source: open, group, purchase, import or owner.
     */
    public function enroll(User $user, Course $course, string $source): CourseEnrollment
    {
        return $this->db->transaction(function () use ($user, $course, $source) {
            $this->hold($course);
            $e = $this->enrollment($user, $course);
            $new = $e === null || $e->ended_at !== null;
            if ($e === null) {
                $e = CourseEnrollment::query()->create(['course_id' => $course->id, 'user_id' => $user->id, 'source' => $source, 'enrolled_at' => now()]);
            } elseif ($e->ended_at !== null) {
                $e->forceFill(['ended_at' => null, 'ended_reason' => null, 'source' => $source])->save();
            } elseif ($e->source === 'group' && $source !== 'group') { // theirs from now on, also when they leave that group
                $e->forceFill(['source' => $source])->save();
            }
            if ($course->group_id) {
                $member = GroupMember::query()->firstOrNew(['group_id' => $course->group_id, 'user_id' => $user->id]);
                if ($member->state === GroupMember::BLOCKED) {
                    throw ValidationException::withMessages(['give' => __('forumwright::courses.kept_out', ['name' => $user->display_name])]);
                }
                if (! $member->exists || $member->state !== 'active') {
                    $member->forceFill(['role' => $member->role ?? GroupMember::MEMBER, 'state' => 'active'])->save();
                    Group::query()->whereKey($course->group_id)->increment('members_count');
                }
            }
            if ($new) {
                $course->increment('students_count');
                if ($course->isClosed()) { // paid for just after it was unpublished, or let back in: they find it under Courses
                    app(Settings::class)->set('courses.any_closed', true);
                }
            }
            $this->groups->flush();

            return $e;
        }, InTurn::TRIES);
    }

    /** Access stops: a refund or dispute ($reason), or the owner took it away. Their progress and questions stay. */
    public function end(User $user, Course $course, ?User $by = null, string $reason = 'owner'): void
    {
        $this->db->transaction(function () use ($user, $course, $by, $reason) {
            $this->hold($course);
            $e = $this->enrollment($user, $course);
            if ($e === null || $e->ended_at !== null) {
                return;
            }
            $e->forceFill(['ended_at' => now(), 'ended_reason' => $reason])->save();
            $course->forceFill(['students_count' => max(0, (int) Course::query()->whereKey($course->id)->value('students_count') - 1)])->save();
            if ($course->group_id) {
                $rows = fn (string $state): int => GroupMember::query()->where('group_id', $course->group_id)->where('user_id', $user->id)->where('role', GroupMember::MEMBER)->where('state', $state)->delete();
                $rows('pending'); // never counted
                if ($rows('active') > 0) {
                    Group::query()->whereKey($course->group_id)->where('members_count', '>', 0)->decrement('members_count');
                }
            }
            $this->groups->flush();
            if ($by !== null) {
                $this->log->record($by, 'course.access_removed', 'course', $course->id, ['user' => $user->id]);
                TellMember::dispatch($user->id, 'course', $course->id.($e->source === 'purchase' ? ':removed_paid' : ':removed'))->afterCommit();
            } elseif (in_array($reason, ['refund', 'dispute'], true)) {
                TellMember::dispatch($user->id, 'course', $course->id.($reason === 'refund' ? ':refunded' : ':disputed'))->afterCommit();
            }
        }, InTurn::TRIES);
    }

    /**
     * The course as one student sees it, in a fixed number of queries: modules with their published lessons
     * (drafts too for instructors), each module's lock, and which lessons are done.
     *
     * @return array{modules: Collection<int, CourseModule>, done: array<int, bool>, state: array<int, array{open: bool, opens_at: ?Carbon, after: ?string}>, required: int, completed: int, percent: int, next: ?CourseLesson}
     */
    public function outline(?User $user, Course $course, ?CourseEnrollment $enrollment, bool $editor = false): array
    {
        $modules = CourseModule::query()->where('course_id', $course->id)->orderBy('position')->orderBy('id')
            ->with(['lessons' => fn ($q) => $editor ? $q : $q->where('status', 'published')])->get();
        $done = $user ? CourseProgress::query()->where('course_id', $course->id)->where('user_id', $user->id)->whereNotNull('completed_at')
            ->pluck('lesson_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all() : [];
        $state = [];
        $previousDone = true;
        $previousTitle = null;
        $required = 0;
        $completed = 0;
        $next = null;
        foreach ($modules as $m) {
            $opensAt = match ($m->unlock) {
                CourseModule::DATE => $m->opensAt($this->zones->site()), // everyone at the same moment
                CourseModule::DAYS => $enrollment?->enrolled_at === null ? null : $this->zones->local($enrollment->enrolled_at->copy()->addDays((int) $m->unlock_days), $user),
                default => null,
            };
            $open = $editor || match ($m->unlock) {
                CourseModule::DATE => $opensAt === null || $opensAt->isPast(),
                CourseModule::DAYS => $enrollment !== null && $opensAt !== null && $opensAt->isPast(),
                // They've been through it, or have begun it: a lesson added before it doesn't shut it again. A free preview is no beginning.
                CourseModule::AFTER => $previousDone || $enrollment?->completed_at !== null
                    || $m->lessons->contains(fn (CourseLesson $l) => ! $l->preview && isset($done[$l->id])),
                default => true,
            };
            $state[$m->id] = ['open' => $open, 'opens_at' => $open ? null : $opensAt, 'after' => ! $open && $m->unlock === CourseModule::AFTER ? $previousTitle : null];
            $moduleDone = true;
            foreach ($m->lessons as $l) {
                if (! $l->isPublished()) {
                    continue;
                }
                if ($l->required) {
                    $required++;
                    if (isset($done[$l->id])) {
                        $completed++;
                    } else {
                        $moduleDone = false;
                    }
                }
                if ($next === null && $open && ! isset($done[$l->id])) {
                    $next = $l;
                }
            }
            $previousDone = $moduleDone;
            $previousTitle = $m->title;
        }

        return ['modules' => $modules, 'done' => $done, 'state' => $state, 'required' => $required, 'completed' => $completed,
            'percent' => $required > 0 ? (int) floor($completed * 100 / $required) : 0, 'next' => $next];
    }

    /**
     * May open this lesson now: a free preview, or access plus its module unlocked.
     *
     * @param  array{state: array<int, array{open: bool}>}  $outline
     */
    public function canOpen(?User $user, Course $course, CourseLesson $lesson, array $outline, bool $access): bool
    {
        if (! $lesson->isPublished() && ! $this->canEdit($user, $course)) {
            return false;
        }

        return $lesson->preview || ($access && ($outline['state'][$lesson->module_id]['open'] ?? false));
    }

    /** The same, asked from nothing: the course is there for them, and they may open this lesson of it now. */
    public function opens(?User $user, Course $course, CourseLesson $lesson): bool
    {
        $enrollment = $this->enrollment($user, $course);

        return $this->canSee($user, $course, $enrollment)
            && $this->canOpen($user, $course, $lesson, $this->outline($user, $course, $enrollment, $this->canEdit($user, $course)), $this->hasAccess($user, $course, $enrollment));
    }

    /**
     * The questions under a lesson are there for whoever may open the lesson: not ahead of a module that unlocks later, and
     * not after the lesson became a draft again. Any other post: yes.
     */
    public function threadOpens(?User $user, Post $post): bool
    {
        if ($post->courseLesson() === null) {
            return true;
        }
        $lesson = CourseLesson::query()->where('post_id', $post->id)->first(); // as it is now: what courseLesson() remembers may be from before it was taken back
        $course = $lesson === null ? null : Course::query()->find($lesson->course_id);

        return $lesson !== null && $course !== null && $this->opens($user, $course, $lesson);
    }

    /** Mark a lesson done (or not), then whether the course is finished. Returns the new percent. */
    public function complete(User $user, Course $course, CourseLesson $lesson, bool $done, ?string $zone = null): int
    {
        $e = $this->enrollment($user, $course);
        // Only a lesson they can open: a module that hasn't unlocked yet can't be ticked off ahead of time.
        if ($done && ! $this->canOpen($user, $course, $lesson, $this->outline($user, $course, $e, $this->canEdit($user, $course)), true)) {
            throw new AuthorizationException;
        }
        $was = CourseProgress::query()->where('lesson_id', $lesson->id)->where('user_id', $user->id)->first()?->completed_at;
        CourseProgress::query()->updateOrCreate(
            ['lesson_id' => $lesson->id, 'user_id' => $user->id],
            ['course_id' => $course->id, 'completed_at' => $done ? ($was ?? now()) : null], // ticked again, it keeps its first day
        );
        $o = $this->outline($user, $course, $e);
        // Finished stays finished, whatever is added to the course later. Only they themselves take it back, by unticking a
        // lesson it was finished with; not while something newer is still open, or ticking it again wouldn't bring it back.
        if (! $done && $was !== null && $e?->completed_at !== null && $was->lte($e->completed_at)
            && $lesson->required && $lesson->isPublished() && $o['required'] <= $o['completed'] + 1) {
            $e->forceFill(['completed_at' => null])->save();
        }
        $this->finish($user, $course, $e, $o, $zone);

        return $o['percent'];
    }

    /**
     * Finished, if everything required is done: once, also with two pages open. Asked when a lesson is ticked, and when they open
     * the course: what was missing may have been taken away since, and then there's nothing left to tick.
     *
     * @param  array{required: int, completed: int}  $outline
     */
    public function finish(User $user, Course $course, ?CourseEnrollment $e, array $outline, ?string $zone = null): void
    {
        $this->finishedUrl = null;
        if ($e === null || $e->completed_at !== null || $outline['required'] === 0 || $outline['completed'] < $outline['required']) {
            return;
        }
        $first = CourseEnrollment::query()->whereKey($e->id)->whereNull('completed_at')->update(['completed_at' => now()]) === 1;
        $e->refresh();
        if ($first) {
            event($event = new CourseFinished($user, $course, $e, $zone));
            $this->finishedUrl = $event->url;
        }
    }

    /** Video watched this far (seconds): at 90% of an uploaded video the lesson counts as done. */
    public function watched(User $user, Course $course, CourseLesson $lesson, int $seconds, ?string $zone = null): bool
    {
        $p = CourseProgress::query()->firstOrNew(['lesson_id' => $lesson->id, 'user_id' => $user->id]);
        $p->forceFill(['course_id' => $course->id, 'watched_seconds' => max($p->watched_seconds ?? 0, $seconds)])->save();
        if ($p->completed_at === null && $lesson->video_seconds && $p->watched_seconds >= $lesson->video_seconds * 0.9) {
            $this->complete($user, $course, $lesson, true, $zone);

            return true;
        }

        return false;
    }

    public function seen(User $user, Course $course, CourseLesson $lesson): void
    {
        CourseEnrollment::query()->where('course_id', $course->id)->where('user_id', $user->id)
            ->update(['last_lesson_id' => $lesson->id, 'last_seen_at' => now()]);
    }

    /** The lesson's questions thread, made on the first question: a thread in the course's hidden group. */
    public function thread(Course $course, CourseLesson $lesson): Post
    {
        return $this->db->transaction(function () use ($course, $lesson) {
            $fresh = CourseLesson::query()->lockForUpdate()->findOrFail($lesson->id);
            if ($fresh->post_id && ($p = Post::query()->find($fresh->post_id)) !== null) {
                return $p;
            }
            $p = new Post;
            $p->forceFill([
                'group_id' => $course->group_id, 'user_id' => $course->created_by ?? 0, 'kind' => Post::THREAD,
                'title' => mb_substr($lesson->title, 0, 160), 'body' => '<p>'.e(__('forumwright::courses.thread_body', ['lesson' => $lesson->title])).'</p>',
            ])->save();
            $fresh->forceFill(['post_id' => $p->id])->save();
            $lesson->setAttribute('post_id', $p->id);

            return $p;
        });
    }

    /** The lesson a course-group thread belongs to, for its address (notifications, mentions, the reply forms). */
    public static function lessonForThread(Post $post): ?CourseLesson
    {
        // For this request or this job only: a queue worker lives for hours, and meanwhile a course can get another address.
        $known = app('forumwright.thread-lessons');

        return $known[$post->id] ??= CourseLesson::query()->with('course:id,slug')->where('post_id', $post->id)->first();
    }

    /**
     * @param  class-string<Model>  $model
     * @param  list<string>  $reserved
     */
    private function freeSlug(string $model, string $base, array $reserved): string
    {
        $slug = $base;
        for ($i = 2; $model::query()->withoutGlobalScopes()->where('slug', $slug)->exists() || in_array($slug, $reserved, true); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    private function group(Course $course): ?Group
    {
        return $course->group_id ? ($course->relationLoaded('group') ? $course->group : $course->group()->first()) : null;
    }
}
