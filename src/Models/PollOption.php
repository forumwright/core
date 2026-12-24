<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $poll_id
 * @property string $text
 * @property int $position
 * @property int $votes_count
 */
final class PollOption extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['position' => 'integer', 'votes_count' => 'integer'];
    }
}
