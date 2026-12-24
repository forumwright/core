<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $post_id
 * @property string $path
 * @property int $width
 * @property int $height
 * @property int $position
 */
class PostImage extends Model
{
    public $timestamps = false;

    protected $fillable = ['post_id', 'path', 'width', 'height', 'position'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'position' => 'integer'];
    }
}
