<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Two members' connection. One row per pair, user_id always the lower id, so a pair can't be stored twice.
 *
 * @property int $id
 * @property int $user_id
 * @property int $other_id
 * @property int $label_id
 * @property string $status pending | accepted
 * @property int|null $requested_by
 * @property int|null $subject_id
 * @property Carbon|null $accepted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ConnectionLabel $label
 */
class Connection extends Model
{
    protected $fillable = ['user_id', 'other_id', 'label_id', 'status', 'requested_by', 'subject_id', 'accepted_at'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    /** @return BelongsTo<ConnectionLabel, $this> */
    public function label(): BelongsTo
    {
        return $this->belongsTo(ConnectionLabel::class, 'label_id');
    }

    public function otherThan(int $userId): int
    {
        return $this->user_id === $userId ? $this->other_id : $this->user_id;
    }

    public function isAccepted(): bool
    {
        return $this->status === 'accepted';
    }
}
