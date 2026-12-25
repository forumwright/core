<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $course_id
 * @property string $title
 * @property int $position
 * @property string $unlock now | date | days | after (the previous module is finished)
 * @property Carbon|null $unlock_at a day, kept as its midnight in UTC: opensAt() is the moment
 * @property int|null $unlock_days
 */
final class CourseModule extends Model
{
    public const NOW = 'now';

    public const DATE = 'date';

    public const DAYS = 'days';

    public const AFTER = 'after';

    protected $fillable = ['course_id', 'title', 'position', 'unlock', 'unlock_at', 'unlock_days'];

    protected function casts(): array
    {
        return ['unlock_at' => 'datetime', 'position' => 'integer', 'unlock_days' => 'integer'];
    }

    /** When the chosen day begins there; null without one. */
    public function opensAt(string $zone): ?Carbon
    {
        return $this->unlock_at === null ? null : Carbon::parse($this->unlock_at->copy()->utc()->toDateString(), $zone);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<CourseLesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(CourseLesson::class, 'module_id')->orderBy('position')->orderBy('id');
    }
}
