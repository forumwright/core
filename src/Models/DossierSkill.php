<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A skill on a dossier, with a level from 0 to 100 or none, picked from the admin's catalogue or typed by the member.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $category
 * @property int|null $level null: they haven't said
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DossierSkill extends Model
{
    protected $fillable = ['user_id', 'name', 'category', 'level', 'position'];

    protected function casts(): array
    {
        return ['level' => 'integer', 'position' => 'integer'];
    }
}
