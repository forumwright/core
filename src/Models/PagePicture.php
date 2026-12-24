<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A picture uploaded for a page, kept in up to three widths on the public disk under a random name.
 *
 * @property int $id
 * @property int|null $page_id
 * @property string $path
 * @property string $ext
 * @property string $widths
 * @property int $width
 * @property int $height
 * @property Carbon|null $created_at
 */
class PagePicture extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return array<int, string> width => path on the public disk, smallest first */
    public function files(): array
    {
        $files = [];
        foreach (explode(',', $this->widths) as $w) {
            $files[(int) $w] = $this->path.'-'.$w.'.'.$this->ext;
        }

        return $files;
    }

    /** @return array<int, string> width => address */
    public function urls(): array
    {
        return array_map(fn (string $f): string => Storage::disk('public')->url($f), $this->files());
    }
}
