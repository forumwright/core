<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $course_id
 * @property int $user_id
 * @property string $source open | group | purchase | import | owner
 * @property Carbon $enrolled_at
 * @property Carbon|null $completed_at
 * @property int|null $last_lesson_id
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $ended_at access stopped (a refund, or the owner took it away); progress is kept
 * @property string|null $ended_reason refund | dispute | owner
 */
final class CourseEnrollment extends Model
{
    public $timestamps = false;

    protected $fillable = ['course_id', 'user_id', 'source', 'enrolled_at', 'completed_at', 'last_lesson_id', 'last_seen_at', 'ended_at', 'ended_reason'];

    protected function casts(): array
    {
        return ['enrolled_at' => 'datetime', 'completed_at' => 'datetime', 'last_seen_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }
}
