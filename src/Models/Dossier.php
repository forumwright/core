<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The professional side of a member's profile: headline, current role, what they're open to, and who may see
 * each section (everyone, members or only them). Entries and skills hang off the member, not this row.
 *
 * @property int $user_id
 * @property string|null $headline
 * @property string|null $current_role
 * @property list<string>|null $open_to
 * @property array<string, string>|null $visibility
 * @property array<string, mixed>|null $resume what they chose for their resume (ResumeChoices): for them alone, never on the profile
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Dossier extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'headline', 'current_role', 'open_to', 'visibility', 'resume'];

    protected $hidden = ['resume'];

    protected function casts(): array
    {
        return ['open_to' => 'array', 'visibility' => 'array', 'resume' => 'array'];
    }
}
