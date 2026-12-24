<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $lesson_id
 * @property string $name
 * @property string $path on the private disk
 * @property int $size
 * @property string|null $mime
 * @property int $downloads
 * @property int $position
 */
final class CourseFile extends Model
{
    protected $fillable = ['lesson_id', 'name', 'path', 'size', 'mime', 'position'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'downloads' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<CourseLesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(CourseLesson::class, 'lesson_id');
    }

    /** A short badge for the file type: PDF, XLS, ZIP… */
    public function badge(): string
    {
        $ext = strtolower(pathinfo($this->name, PATHINFO_EXTENSION));

        return match (true) {
            in_array($ext, ['xls', 'xlsx', 'csv', 'ods'], true) => 'XLS',
            in_array($ext, ['doc', 'docx', 'odt', 'rtf'], true) => 'DOC',
            in_array($ext, ['zip', 'rar', '7z', 'gz'], true) => 'ZIP',
            in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true) => 'IMG',
            in_array($ext, ['mp3', 'wav', 'm4a', 'ogg'], true) => 'MP3',
            $ext === '' => 'FILE',
            default => strtoupper(substr($ext, 0, 4)),
        };
    }

    public function sizeLabel(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
