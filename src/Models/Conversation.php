<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property bool $is_group
 * @property string|null $title
 * @property int|null $created_by
 * @property int $last_message_id
 * @property Carbon|null $last_message_at
 */
class Conversation extends Model
{
    protected $fillable = ['is_group', 'title', 'created_by'];

    protected function casts(): array
    {
        return ['is_group' => 'boolean', 'last_message_id' => 'integer', 'last_message_at' => 'datetime'];
    }

    /** @return HasMany<Participant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
