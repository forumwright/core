<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property string|null $key
 * @property string $name
 * @property string $color
 * @property string|null $description
 * @property int $position
 * @property bool $grants_all
 * @property string|null $auto
 * @property int|null $trust_min
 * @property int|null $trust_max
 * @property bool $show_on_profile
 * @property-read Pivot|null $pivot loaded through User::assignedRoles()
 */
class Role extends Model
{
    public const AUTO_TRUST = 'trust';

    public const AUTO_PENDING = 'pending';

    public const AUTO_GUEST = 'guest';

    protected $fillable = ['name', 'color', 'description', 'position', 'auto', 'trust_min', 'trust_max', 'show_on_profile'];

    protected function casts(): array
    {
        return [
            'position' => 'integer', 'grants_all' => 'boolean', 'show_on_profile' => 'boolean',
            'trust_min' => 'integer', 'trust_max' => 'integer',
        ];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'role_user')->withPivot('id', 'expires_at', 'granted_by', 'created_at');
    }

    /** Core roles can be renamed and recoloured but not deleted. */
    public function isCore(): bool
    {
        return $this->key !== null;
    }

    public function isAutomatic(): bool
    {
        return $this->auto !== null;
    }

    /** How a member gets this role, in words. */
    public function howGiven(): string
    {
        return match ($this->auto) {
            self::AUTO_TRUST => $this->trust_max !== null && $this->trust_max === $this->trust_min
                ? __('forumwright::access.given_trust_exact', ['level' => $this->trust_min])
                : ($this->trust_max === null
                    ? __('forumwright::access.given_trust_from', ['level' => (int) $this->trust_min])
                    : __('forumwright::access.given_trust_range', ['min' => (int) $this->trust_min, 'max' => $this->trust_max])),
            self::AUTO_PENDING => __('forumwright::access.given_pending'),
            self::AUTO_GUEST => __('forumwright::access.given_guest'),
            default => $this->grants_all ? __('forumwright::access.given_owner') : __('forumwright::access.given_hand'),
        };
    }
}
