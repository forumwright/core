<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One member's place in a conversation.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $user_id
 * @property string $state active | request | left
 * @property int $last_read_message_id
 * @property int $emailed_message_id
 * @property bool $muted
 * @property Carbon|null $joined_at
 * @property Carbon|null $left_at
 */
class Participant extends Model
{
    public const ACTIVE = 'active';

    public const REQUEST = 'request';

    public const LEFT = 'left';

    protected $table = 'conversation_participants';

    public $timestamps = false;

    protected $fillable = ['conversation_id', 'user_id', 'state', 'last_read_message_id', 'muted', 'joined_at', 'left_at'];

    protected function casts(): array
    {
        return ['last_read_message_id' => 'integer', 'muted' => 'boolean', 'joined_at' => 'datetime', 'left_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
