<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $group_id
 * @property int $user_id
 * @property string $role owner | moderator | member
 * @property string $state active | pending | blocked (kept out: not a member, and can't become one)
 * @property string|null $answer
 * @property int|null $invited_by
 * @property bool $by_link they came with the group's link
 * @property Carbon|null $created_at
 * @property-read User|null $user
 * @property-read User|null $host
 */
class GroupMember extends Model
{
    public const UPDATED_AT = null;

    public const OWNER = 'owner';

    public const MODERATOR = 'moderator';

    public const MEMBER = 'member';

    public const BLOCKED = 'blocked';

    protected $casts = ['by_link' => 'boolean'];

    protected $fillable = ['group_id', 'user_id', 'role', 'state', 'answer'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> who invited them */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function isStaff(): bool
    {
        return $this->state === 'active' && in_array($this->role, [self::OWNER, self::MODERATOR], true);
    }
}
