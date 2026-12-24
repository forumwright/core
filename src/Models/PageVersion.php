<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A page as it was each time it was published, and the drafts an earlier version took the place of.
 *
 * @property int $id
 * @property int $page_id
 * @property array{blocks: list<array<string, mixed>>, look: array<string, mixed>|null} $live
 * @property list<int>|null $pictures
 * @property bool $draft
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
class PageVersion extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['live' => 'array', 'pictures' => 'array', 'draft' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
