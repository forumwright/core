<?php

namespace Forumwright\Models;

use Forumwright\Access\HasPermissionScope;
use Forumwright\Groups\GoneGroups;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A group: a place with its own members, moderators, rules and (through Allow here / Block here) its own
 * permissions. Public groups can be read by anyone; private ones only by members.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string|null $tagline
 * @property string|null $about
 * @property string|null $rules
 * @property string|null $category
 * @property string $color
 * @property string|null $banner_path
 * @property int $banner_focus
 * @property int|null $paid_amount set by Forumwright Pro (paid groups), in the smallest unit of the currency
 * @property string|null $paid_currency
 * @property string|null $paid_interval month, year or once
 * @property string|null $paid_perks
 * @property int|null $course_id set on a course's own hidden group, which never shows in lists, the feed or search
 * @property string $visibility public | private
 * @property string|null $join_question
 * @property int|null $created_by
 * @property bool $members_invite every member may invite others, by name
 * @property int $members_count
 * @property int $posts_count
 * @property Carbon|null $last_post_at
 * @property Carbon|null $deleting_at it's gone for everyone; what was in it is still being deleted (GroupRemoval)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Group extends Model implements HasPermissionScope
{
    public const PUBLIC = 'public';

    public const PRIVATE = 'private';

    /** Nothing finds one on its way out but who asks for it by name (withoutGlobalScope). Its posts still know it, and GroupAccess says no. */
    public const GOING = 'going';

    protected static function booted(): void
    {
        self::addGlobalScope(self::GOING, fn (Builder $q) => $q->whereNull($q->qualifyColumn('deleting_at')));
    }

    public function isGoing(): bool
    {
        return ($this->attributes['deleting_at'] ?? null) !== null;
    }

    /** An old link to one that was deleted says so, if everyone could read it. */
    public function resolveRouteBinding($value, $field = null)
    {
        $group = parent::resolveRouteBinding($value, $field);
        if ($group === null && GoneGroups::wasPublicAt((string) $value)) {
            throw new HttpResponseException(response()->view('forumwright::groups.gone', status: 410));
        }

        return $group;
    }

    protected $fillable = ['slug', 'name', 'tagline', 'about', 'rules', 'category', 'color', 'visibility', 'join_question', 'created_by'];

    protected $attributes = ['color' => '#1e3a8a', 'visibility' => 'public', 'members_invite' => false, 'members_count' => 0, 'posts_count' => 0];

    protected function casts(): array
    {
        return ['members_invite' => 'boolean', 'members_count' => 'integer', 'posts_count' => 'integer', 'last_post_at' => 'datetime', 'deleting_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<GroupMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function isPrivate(): bool
    {
        return $this->visibility === self::PRIVATE;
    }

    /** @return list<string> */
    public function ruleList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->rules) ?: [])));
    }

    public function letter(): string
    {
        return mb_strtoupper(mb_substr($this->name, 0, 1));
    }

    public function url(): string
    {
        return route('forumwright.groups.show', $this);
    }

    public function permissionScopeType(): string
    {
        return 'group';
    }

    public function permissionScopeId(): int
    {
        return $this->id;
    }

    public function permissionScopeLabel(): string
    {
        return $this->name;
    }

    public function bannerUrl(): ?string
    {
        return $this->banner_path ? Storage::disk('public')->url($this->banner_path) : null;
    }
}
