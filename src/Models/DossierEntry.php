<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of a dossier: a job or a degree on the timeline, a certificate, a language or a link.
 *
 * @property int $id
 * @property int $user_id
 * @property string $kind work|education|certificate|language|link
 * @property string $title
 * @property string|null $org
 * @property string|null $location
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on nobody said: with a start, they're still there
 * @property bool $starts_year_only only the year of the date is known
 * @property bool $ends_year_only
 * @property string|null $description
 * @property string|null $url
 * @property string|null $cefr
 * @property int|null $level
 * @property string|null $image_path
 * @property string|null $visibility
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DossierEntry extends Model
{
    public const KINDS = ['work', 'education', 'certificate', 'language', 'link'];

    protected $fillable = ['user_id', 'kind', 'title', 'org', 'location', 'starts_on', 'starts_year_only', 'ends_on', 'ends_year_only', 'description', 'url', 'cefr', 'level', 'image_path', 'visibility', 'position'];

    protected $attributes = ['starts_year_only' => false, 'ends_year_only' => false];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'starts_year_only' => 'boolean', 'ends_year_only' => 'boolean', 'level' => 'integer', 'position' => 'integer'];
    }
}
