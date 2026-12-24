<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $course_id
 * @property int $module_id
 * @property string $title
 * @property int $position
 * @property string|null $body
 * @property string $video_kind none | embed | upload
 * @property string|null $video_url
 * @property string|null $video_path
 * @property int|null $video_seconds
 * @property int $minutes
 * @property bool $preview anyone may open it, enrolled or not
 * @property bool $required counts toward finishing the course
 * @property string $status draft | published
 * @property int|null $post_id the lesson's questions: a thread in the course's hidden group, made on the first question
 */
final class CourseLesson extends Model
{
    protected $fillable = ['course_id', 'module_id', 'title', 'position', 'body', 'video_kind', 'video_url', 'video_path', 'video_seconds', 'minutes', 'preview', 'required', 'status'];

    protected $attributes = ['video_kind' => 'none', 'minutes' => 0, 'preview' => false, 'required' => true, 'status' => 'published'];

    protected function casts(): array
    {
        return ['preview' => 'boolean', 'required' => 'boolean', 'minutes' => 'integer', 'position' => 'integer', 'video_seconds' => 'integer'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<CourseModule, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(CourseModule::class, 'module_id');
    }

    /** @return HasMany<CourseFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(CourseFile::class, 'lesson_id')->orderBy('position')->orderBy('id');
    }

    /** @return BelongsTo<Post, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function slug(): string
    {
        return Str::slug(Str::limit($this->title, 60, '')) ?: 'lesson';
    }

    public function url(Course $course): string
    {
        return route('forumwright.courses.lesson', ['course' => $course->slug, 'lesson' => $this->id.'-'.$this->slug()]);
    }
}
