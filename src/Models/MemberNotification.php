<?php

namespace Forumwright\Models;

use Forumwright\Notifications\Preferences;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One thing to tell a member. Alike things fold into one row while it's unread ("Aiko and 3 others replied").
 *
 * @property int $id
 * @property int $user_id
 * @property string $kind reply|reply_to_reply|vote|reaction|best_answer|follow|mention|mail_waiting|group_owner|passkey_added|helper_* (Helper\Owners), or an extension's: yourname-badges.earned
 * @property int|null $actor_id
 * @property int|null $post_id
 * @property int|null $reply_id
 * @property int $count
 * @property list<int>|null $actors
 * @property string|null $detail which reaction, with ! for a big one; what an extension's is about
 * @property string|null $fold for an extension's: the same for unread ones that belong together (Notifications\Tell)
 * @property Carbon|null $until nothing is sent after it
 * @property Carbon|null $read_at
 * @property Carbon|null $emailed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MemberNotification extends Model
{
    protected $table = 'member_notifications';

    protected $fillable = ['user_id', 'kind', 'actor_id', 'post_id', 'reply_id', 'count', 'actors', 'detail', 'read_at', 'emailed_at'];

    protected static function booted(): void
    {
        static::creating(fn (self $n) => Preferences::mustKnow($n->kind));
    }

    protected function casts(): array
    {
        return ['actors' => 'array', 'count' => 'integer', 'read_at' => 'datetime', 'emailed_at' => 'datetime', 'until' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** @return BelongsTo<Reply, $this> */
    public function reply(): BelongsTo
    {
        return $this->belongsTo(Reply::class);
    }
}
