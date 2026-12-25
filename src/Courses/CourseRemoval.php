<?php

namespace Forumwright\Courses;

use Closure;
use Forumwright\Access\AuditLog;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Course;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\Notifications\TellMember;
use Forumwright\Reactions\Reactions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Deleting a course. It's gone for everyone at once; its lessons, files, questions and progress follow in the
 * background, a batch at a time. Its row stays, emptied, with the title: what was sold, the certificates people earned
 * and its old address still point somewhere (see Course::DELETED). One that people bought and still have can't go.
 */
final class CourseRemoval
{
    private const BATCH = 200;

    private const SECONDS = 40;

    /** @var (Closure(Course): int)|null how many bought it and still have it */
    private ?Closure $buyers = null;

    /** @var (Closure(Course): ?int)|null the last second someone can still pay on a page that's open now */
    private ?Closure $paying = null;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Courses $courses,
        private readonly GroupAccess $groups,
        private readonly Reactions $reactions,
        private readonly AuditLog $log,
    ) {}

    /**
     * What sells courses says who paid.
     *
     * @param  Closure(Course): int  $buyers
     * @param  Closure(Course): ?int  $paying
     */
    public function sales(Closure $buyers, Closure $paying): void
    {
        $this->buyers = $buyers;
        $this->paying = $paying;
    }

    /**
     * What deleting it means, for whoever is about to.
     *
     * @return array{students: int, buyers: int, through: int, group: ?string, minutes: int}
     */
    public function outlook(Course $course): array
    {
        $has = fn () => $this->db->table('course_enrollments')->where('course_id', $course->id)->whereNull('ended_at');
        $group = $course->access_group_id === null ? null : $this->db->table('groups')->where('id', $course->access_group_id)->first(['name', 'paid_amount']);
        $paid = $group !== null && $group->paid_amount !== null;

        return [
            'students' => $has()->count(),
            'buyers' => max($has()->where('source', 'purchase')->count(), $this->buyers === null ? 0 : ($this->buyers)($course)),
            // Members of a paid group pay for it too, in a way: that ends no subscription, so it's said and not refused.
            // Stripe keeps a payment page open for half an hour at least: until then someone could pay for a course that's gone.
            'minutes' => $this->minutes($course),
            'through' => $paid ? $has()->where('source', 'group')->count() : 0, 'group' => $paid ? (string) $group->name : null,
        ];
    }

    public function delete(User $me, Course $course): void
    {
        if (! $this->courses->canManage($me, $course)) {
            throw new AuthorizationException;
        }
        $this->db->transaction(function () use ($me, $course): void {
            $c = Course::query()->lockForUpdate()->findOrFail($course->id); // a purchase that starts now waits for this, and the other way around
            if ($this->outlook($c)['buyers'] > 0) {
                throw ValidationException::withMessages(['deleteName' => __('forumwright::courses.delete_bought_now')]);
            }
            if (($minutes = $this->minutes($c)) > 0) {
                throw ValidationException::withMessages(['deleteName' => trans_choice('forumwright::courses.delete_paying', $minutes, ['count' => $minutes])]);
            }
            $c->forceFill([
                'status' => Course::DELETED, 'pitch' => null, 'description' => null, 'outcomes' => null, 'access' => Course::OPEN, 'access_group_id' => null,
                'color' => '#2b59c3', 'price_amount' => null, 'price_currency' => null, 'created_by' => null, 'lessons_count' => 0, 'minutes_total' => 0, 'students_count' => 0,
            ])->save();
            $this->log->record($me, 'course.delete', 'course', $c->id, ['title' => $c->title]);
        }, 3);
        $this->courses->remember();
    }

    private function minutes(Course $course): int
    {
        $until = $this->paying === null ? null : ($this->paying)($course);

        return $until === null ? 0 : max(0, (int) ceil(($until - now()->getTimestamp()) / 60));
    }

    /**
     * Even the title goes, and the address made from it: it held someone's name, say, and the law wants it gone. What was
     * sold stays on record as "a deleted course". A certificate keeps its own words: those are its holder's.
     */
    public function blank(User $me, int $courseId): void
    {
        if (! $me->can('settings.manage')) {
            throw new AuthorizationException;
        }
        $c = Course::query()->withoutGlobalScope(Course::DELETED)->where('status', Course::DELETED)->findOrFail($courseId);
        $this->db->transaction(function () use ($me, $c): void {
            $slug = 'deleted-'.$c->id;
            while (Course::query()->withoutGlobalScope(Course::DELETED)->where('slug', $slug)->whereKeyNot($c->id)->exists()) { // a course somebody called "Deleted 12"
                $slug = 'deleted-'.$c->id.'-'.Str::lower(Str::random(6));
            }
            $c->forceFill(['title' => '', 'slug' => $slug])->save();
            Group::query()->whereKey($c->group_id)->update(['name' => $slug, 'slug' => 'gone-'.Str::lower(Str::random(16))]); // still there for a minute or so
            // The log said it too, when the course was made and deleted.
            foreach ($this->db->table('audit_log')->where('subject_type', 'course')->where('subject_id', $c->id)->whereNotNull('details')->get(['id', 'details']) as $line) {
                $details = (array) json_decode((string) $line->details, true);
                if (isset($details['title'])) {
                    unset($details['title']);
                    $this->db->table('audit_log')->where('id', $line->id)->update(['details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                }
            }
            $this->log->record($me, 'course.title_removed', 'course', $c->id);
        });
    }

    /** From the cron line. */
    public function run(): void
    {
        $until = microtime(true) + self::SECONDS;
        foreach (self::unfinished()->orderBy('id')->get() as $course) {
            try {
                while (microtime(true) < $until && $this->step($course));
            } catch (Throwable $e) {
                report($e); // the others still get their turn, and this one is tried again
            }
        }
    }

    /** @return Builder<Course> deleted ones that still have their group: it goes last */
    public static function unfinished(): Builder
    {
        return Course::query()->withoutGlobalScope(Course::DELETED)->where('status', Course::DELETED)->whereNotNull('group_id');
    }

    /** One batch. False when nothing is left. Files go before the rows that name them, so stopping halfway loses none. */
    private function step(Course $course): bool
    {
        return $this->people($course) || $this->progress($course) || $this->questions($course) || $this->lessons($course) || $this->rest($course);
    }

    /** Everyone who had it hears that it's gone. */
    private function people(Course $course): bool
    {
        return $this->db->transaction(function () use ($course): bool {
            $rows = $this->db->table('course_enrollments')->where('course_id', $course->id)->orderBy('id')->limit(self::BATCH)->lockForUpdate()->get(['id', 'user_id', 'ended_at']);
            $this->db->table('course_enrollments')->whereIn('id', $rows->pluck('id')->all())->delete();
            $tell = $rows->whereNull('ended_at')->map(fn ($r) => new TellMember((int) $r->user_id, 'course', $course->id.':deleted'))->values()->all();
            DB::afterCommit(fn () => Queue::bulk($tell)); // a queue outside the database doesn't take part in a rollback

            return $rows->isNotEmpty();
        });
    }

    private function progress(Course $course): bool
    {
        $ids = $this->db->table('course_progress')->where('course_id', $course->id)->limit(1000)->pluck('id')->all();

        return $ids !== [] && $this->db->table('course_progress')->whereIn('id', $ids)->delete() > 0;
    }

    /** The lessons' question threads, in the course's own group: answers first, the newest first (those are the ones below others). */
    private function questions(Course $course): bool
    {
        $post = $this->db->table('posts')->where('group_id', $course->group_id)->orderBy('id')->value('id');
        if ($post === null) {
            return false;
        }
        $replies = $this->db->table('replies')->where('post_id', $post)->orderByDesc('id')->limit(self::BATCH)->pluck('id')->all();
        [$type, $ids, $table] = $replies !== [] ? ['reply', $replies, 'replies'] : ['post', [$post], 'posts'];
        $files = $this->db->table('inline_images')->whereIn($type.'_id', $ids)->pluck('path');
        if ($type === 'post') {
            $files = $files->merge($this->db->table('post_images')->whereIn('post_id', $ids)->pluck('path'));
        }
        Storage::disk('local')->delete($files->all());
        $this->db->transaction(function () use ($type, $ids, $table): void {
            foreach (['votes', 'reports'] as $about) {
                $this->db->table($about)->where('subject_type', $type)->whereIn('subject_id', $ids)->delete();
            }
            $this->reactions->forget($type, $ids);
            $this->db->table($table)->whereIn('id', $ids)->delete();
        });

        return true;
    }

    private function lessons(Course $course): bool
    {
        $lessons = $this->db->table('course_lessons')->where('course_id', $course->id)->orderBy('id')->limit(20)->get(['id', 'video_path']);
        $ids = $lessons->pluck('id')->all();
        Storage::disk('local')->delete([...$lessons->pluck('video_path')->filter()->all(), ...$this->db->table('course_files')->whereIn('lesson_id', $ids)->pluck('path')->all()]);

        return $ids !== [] && $this->db->table('course_lessons')->whereIn('id', $ids)->delete() > 0;
    }

    private function rest(Course $course): bool
    {
        if ($course->cover_path !== null) {
            Storage::disk('public')->delete($course->cover_path);
        }
        $this->db->transaction(function () use ($course): void {
            $this->db->table('course_modules')->where('course_id', $course->id)->delete();
            $this->db->table('courses')->where('id', $course->id)->update(['cover_path' => null, 'group_id' => null]);
            $this->db->table('groups')->where('id', $course->group_id)->where('course_id', $course->id)->delete(); // its members go with it
        });
        $this->groups->flush();

        return false;
    }
}
