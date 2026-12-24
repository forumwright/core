<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $course_id
 * @property int $lesson_id
 * @property int $user_id
 * @property Carbon|null $completed_at
 * @property int $watched_seconds
 */
final class CourseProgress extends Model
{
    public const CREATED_AT = null;

    protected $table = 'course_progress';

    protected $fillable = ['course_id', 'lesson_id', 'user_id', 'completed_at', 'watched_seconds'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'watched_seconds' => 'integer'];
    }
}
