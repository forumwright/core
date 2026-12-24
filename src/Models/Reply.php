<?php

namespace Forumwright\Models;

use Forumwright\Content\RichText;
use Forumwright\Models\Concerns\FromElsewhere;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A reply. parent_id is null for a top-level reply, or a top-level reply's id: two levels, never deeper.
 *
 * @property int $id
 * @property int $post_id
 * @property int|null $user_id
 * @property int|null $parent_id
 * @property string $body
 * @property string|null $search_text
 * @property int $score
 * @property array<string, mixed>|null $reaction_counts kept by Reactions
 * @property int $children_count
 * @property bool $by_email sent from the author's inbox
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 * @property Carbon|null $held_at set while it has yet to be approved, even if removed since
 * @property Carbon|null $edited_at
 * @property int|null $edited_by
 * @property Carbon|null $created_at
 * @property string|null $fed_object where it came from, if it arrived from another server
 */
class Reply extends Model
{
    use FromElsewhere;

    protected $fillable = ['post_id', 'user_id', 'parent_id', 'body'];

    protected $attributes = ['score' => 0, 'children_count' => 0];

    /** The plain-text copy search reads, kept in step with the body on every save. */
    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if ($m->isDirty('body') || $m->search_text === null) {
                $m->search_text = RichText::forSearch((string) $m->body);
            }
        });
    }

    protected function casts(): array
    {
        return ['score' => 'integer', 'children_count' => 'integer', 'hidden_at' => 'datetime', 'held_at' => 'datetime', 'edited_at' => 'datetime', 'by_email' => 'boolean', 'reaction_counts' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
