<?php

namespace Forumwright\Models;

use Forumwright\Passkeys\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $device phone|tablet|computer|key
 * @property string $credential_hash
 * @property string $record
 * @property string $site
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 */
class Passkey extends Model
{
    protected $guarded = [];

    protected $hidden = ['record', 'credential_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /** False after the community moved: a browser only offers it on the address it was made for. */
    public function worksHere(): bool
    {
        return $this->site === Site::id();
    }
}
