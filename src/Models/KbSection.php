<?php

namespace Forumwright\Models;

use Forumwright\Access\HasPermissionScope;
use Forumwright\Knowledge\Articles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A section of the knowledge base. Sections nest one level, and are permission places like tags and groups. What may be
 * read, and by whom, is only ever asked of Knowledge\Articles.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property string $icon
 * @property string $color
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class KbSection extends Model implements HasPermissionScope
{
    /** Addresses under /kb that aren't sections. */
    public const RESERVED = ['write', 'search'];

    protected $fillable = ['parent_id', 'slug', 'name', 'description', 'icon', 'color', 'position'];

    protected $attributes = ['parent_id' => null, 'description' => null, 'icon' => 'book', 'color' => '#2b59c3', 'position' => 0];

    protected static function booted(): void
    {
        self::saved(fn () => app(Articles::class)->flush());
        self::deleted(fn () => app(Articles::class)->flush());
    }

    protected function casts(): array
    {
        return ['parent_id' => 'integer', 'position' => 'integer'];
    }

    public function url(): string
    {
        return route('forumwright.kb.section', $this->slug);
    }

    public function permissionScopeType(): string
    {
        return 'kb_section';
    }

    public function permissionScopeId(): int
    {
        return $this->id;
    }

    public function permissionScopeLabel(): string
    {
        return $this->name;
    }
}
