<?php

namespace Forumwright\Models;

use Forumwright\Access\HasPermissionScope;
use Forumwright\Forum\TagPermissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A tag in the open forum: discussions are filed under one main tag (it decides who can see and reply)
 * and up to three more. Tags nest one level (Support › Bugs) and are permission places, like groups.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property string $color
 * @property string|null $description
 * @property int $position
 * @property bool $own_permissions
 * @property bool $waits_for_answer what's asked here is listed under "Waiting for an answer" (TagAccess::waiting)
 * @property int $discussions_count
 * @property int|null $moving_to being deleted: where its discussions are going (Forum\TagMoves)
 * @property Carbon|null $last_posted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Tag extends Model implements HasPermissionScope
{
    protected $fillable = ['parent_id', 'name', 'slug', 'color', 'description', 'position', 'own_permissions', 'waits_for_answer'];

    /** @var array<string, mixed> */
    protected $attributes = ['color' => '#2b59c3', 'position' => 0, 'discussions_count' => 0, 'own_permissions' => false, 'waits_for_answer' => false];

    protected function casts(): array
    {
        return ['last_posted_at' => 'datetime', 'own_permissions' => 'boolean', 'waits_for_answer' => 'boolean', 'moving_to' => 'integer'];
    }

    /** However it's deleted: the tags inside that went by its rules keep them as their own, or a closed one would open. */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            app(TagPermissions::class)->handDown($this);

            return parent::delete();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The tag whose rules count for this one: itself, or going up, the first with permissions of its own, or the top one.
     *
     * @param  Collection<int, Tag>  $all  every tag by id: no query per level
     */
    public function ruledBy(Collection $all): self
    {
        $at = $this;
        $been = [(int) $this->id => true]; // two tags inside each other end it, too
        while ($at->parent_id !== null && ! $at->own_permissions && ! isset($been[$at->parent_id]) && ($up = $all->get($at->parent_id)) !== null) {
            $been[$at->parent_id] = true;
            $at = $up;
        }

        return $at;
    }

    /** @return BelongsTo<Tag, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Tag::class, 'parent_id');
    }

    /** @return HasMany<Tag, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Tag::class, 'parent_id')->orderBy('position')->orderBy('name');
    }

    /** @return BelongsToMany<Post, $this> */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_tag')->withPivot('is_primary');
    }

    public function url(): string
    {
        return route('forumwright.tags.show', $this->slug);
    }

    public function permissionScopeType(): string
    {
        return 'tag';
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
