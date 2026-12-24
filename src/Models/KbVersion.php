<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An article as it was published once. Only publishing makes one; saving a draft never does.
 *
 * @property int $id
 * @property int $article_id
 * @property int $number
 * @property string $title
 * @property string|null $summary
 * @property string|null $body
 * @property int|null $minutes
 * @property string|null $needs
 * @property string|null $checked_version
 * @property int|null $section_id
 * @property int|null $user_id
 * @property Carbon|null $created_at
 */
final class KbVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['article_id', 'number', 'section_id', 'title', 'summary', 'body', 'minutes', 'needs', 'checked_version', 'user_id'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'section_id' => 'integer', 'minutes' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
