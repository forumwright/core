<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invitation into a group: to one member, or (without one) the group's link. Never a membership: those are in group_members.
 *
 * @property int $id
 * @property int $group_id
 * @property int|null $user_id
 * @property int|null $invited_by
 * @property string|null $note
 * @property int|null $link_id
 * @property string|null $code_hash
 * @property string|null $code
 * @property int $uses
 * @property int|null $max_uses
 * @property Carbon $ends_at
 * @property string|null $answer
 * @property int $noes
 * @property Carbon|null $answered_at
 * @property Carbon|null $created_at
 * @property-read Group|null $group
 * @property-read User|null $user
 * @property-read User|null $by
 */
class GroupInvite extends Model
{
    public const NO = 'no';

    public const NEVER = 'never';

    protected $guarded = [];

    protected $hidden = ['code', 'code_hash'];

    protected $attributes = ['uses' => 0, 'noes' => 0];

    protected function casts(): array
    {
        return ['uses' => 'integer', 'max_uses' => 'integer', 'noes' => 'integer', 'ends_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isLink(): bool
    {
        return $this->user_id === null;
    }

    public function isFull(): bool
    {
        return $this->max_uses !== null && $this->uses >= $this->max_uses;
    }
}
