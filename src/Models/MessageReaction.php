<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $message_id
 * @property int $user_id
 * @property string $emoji
 */
class MessageReaction extends Model
{
    public $timestamps = false;

    protected $fillable = ['message_id', 'user_id', 'emoji'];
}
