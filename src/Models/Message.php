<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int|null $user_id
 * @property string $body
 * @property int|null $reply_to_id
 * @property string|null $attachment_path
 * @property int|null $attachment_width
 * @property int|null $attachment_height
 * @property string|null $kind null: words. Otherwise what it is (Messaging\MessageKinds)
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $edited_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 */
class Message extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['conversation_id', 'user_id', 'body', 'reply_to_id', 'attachment_path', 'attachment_width', 'attachment_height', 'kind', 'meta'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime', 'attachment_width' => 'integer', 'attachment_height' => 'integer', 'meta' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Message, $this> */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'reply_to_id');
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return HasMany<MessageReaction, $this> */
    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }
}
