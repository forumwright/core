<?php

namespace Forumwright\Embeds\Places;

use Forumwright\Courses\Courses as Rules;
use Forumwright\Embeds\Place;
use Forumwright\Models\Course;
use Forumwright\Models\CourseEnrollment;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/** A course, and how far this reader is with it. Nobody else sees that. */
final class Courses implements Place
{
    public function __construct(private readonly Rules $rules) {}

    public function key(string $path, string $part): ?string
    {
        return preg_match('~^courses/([a-z0-9-]+)$~', $path, $m) && ! in_array($m[1], Rules::RESERVED, true) ? $m[1] : null;
    }

    public function open(array $keys, ?User $reader): array
    {
        $courses = $this->rules->listed($reader)->whereIn('slug', $keys)->with('creator:id,handle,display_name,avatar_path')->withCount('modules')->get();
        $takes = $reader === null || $courses->isEmpty() ? collect() : CourseEnrollment::query()->where('user_id', $reader->id)
            ->whereIn('course_id', $courses->modelKeys())->whereNull('ended_at')->pluck('course_id');
        $done = $reader === null || $takes->isEmpty() ? collect() : DB::table('course_progress')->where('user_id', $reader->id)->whereIn('course_id', $takes)
            ->whereNotNull('completed_at')->groupBy('course_id')->selectRaw('course_id, count(*) as n')->pluck('n', 'course_id');

        return $courses->mapWithKeys(fn (Course $c): array => [$c->slug => ['forumwright::embeds.course', [
            'course' => $c, 'done' => $takes->contains($c->id) ? min((int) ($done[$c->id] ?? 0), $c->lessons_count) : null,
        ]]])->all();
    }
}
