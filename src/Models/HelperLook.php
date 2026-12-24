<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One new post the AI helper looked at, and what became of it.
 *
 * @property int $id
 * @property string $subject p12, r34, or n56 ("it didn't help" under reply 56)
 * @property int $post_id
 * @property int|null $reply_id null: the post that started the discussion
 * @property string $did
 * @property string|null $why
 * @property array{check?: array{is: string, asks: bool, words: string}, problem?: string, missing?: string, checked?: list<array{type: string, id: int}>, back?: bool}|null $note
 * @property array{kind: string, html: string, sources: list<array{n: int, type: string, id: int, anchor: ?string, heading: string}>}|null $answer
 * @property int|null $handled_by
 * @property Carbon|null $started_at
 * @property Carbon|null $told_at
 * @property Carbon|null $created_at
 */
final class HelperLook extends Model
{
    public const UPDATED_AT = null;

    public const NEW = 'new';

    public const ANSWERED = 'answered';

    /** It asked for one missing detail. */
    public const ASKED = 'asked';

    /** Handed to a person. */
    public const PERSON = 'person';

    /** Its answer waits for staff to post it. */
    public const WAITING = 'waiting';

    /** The waiting answer was discarded, or something new was written first. */
    public const DROPPED = 'dropped';

    public const ALONE = 'alone';

    /** The monthly limit, or a pause: looked at again if that ends within a day. */
    public const STOPPED = 'stopped';

    protected $fillable = ['subject', 'post_id', 'reply_id', 'did', 'why', 'note', 'answer', 'handled_by', 'started_at', 'told_at', 'created_at'];

    protected $attributes = ['did' => self::NEW];

    protected function casts(): array
    {
        return ['note' => 'array', 'answer' => 'array', 'started_at' => 'datetime', 'told_at' => 'datetime'];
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
