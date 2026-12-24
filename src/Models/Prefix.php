<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A label in front of a discussion's title: [Question], [Guide], [Solved]. It can be kept for staff, kept to
 * some tags, and one prefix can be set automatically when a best answer is picked.
 *
 * @property int $id
 * @property string $label
 * @property string $color
 * @property int $position
 * @property bool $staff_only
 * @property bool $marks_solved
 * @property list<int>|null $tag_ids
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Prefix extends Model
{
    protected $fillable = ['label', 'color', 'position', 'staff_only', 'marks_solved', 'tag_ids'];

    /** @var array<string, mixed> */
    protected $attributes = ['color' => '#475569', 'position' => 0, 'staff_only' => false, 'marks_solved' => false];

    protected function casts(): array
    {
        return ['staff_only' => 'boolean', 'marks_solved' => 'boolean', 'tag_ids' => 'array'];
    }

    public function allowsTag(int $tagId): bool
    {
        return $this->tag_ids === null || $this->tag_ids === [] || in_array($tagId, array_map('intval', $this->tag_ids), true);
    }
}
