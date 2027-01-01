<?php

namespace Forumwright\Models;

use Forumwright\Pages\OwnAddress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A page someone built: the home page, or (Pro) any other.
 *
 * @property int $id
 * @property string $kind home | page
 * @property string|null $slug null for the home page
 * @property string $title
 * @property list<array<string, mixed>> $blocks the draft
 * @property array<string, mixed>|null $look
 * @property array{blocks: list<array<string, mixed>>, look: array<string, mixed>|null}|null $live
 * @property array{parts: list<array<string, mixed>>, look: array<string, mixed>|null, facts: list<array<string, mixed>>, picture?: mixed, css?: string, fonts?: list<string>}|null $drawn
 * @property list<int>|null $pictures
 * @property int $rev
 * @property int $version
 * @property string $audience everyone | members | group
 * @property int|null $group_id
 * @property string|null $menu_name
 * @property string|null $search_title
 * @property string|null $description
 * @property bool $noindex
 * @property int|null $share_picture
 * @property string|null $share_alt what that picture shows
 * @property Carbon|null $published_at
 * @property Carbon|null $publish_at
 * @property Carbon|null $unpublish_at
 * @property array<string, mixed>|null $waiting what takes effect at publish_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $editing_by
 * @property string|null $preview_key
 * @property string|null $editing_key
 * @property Carbon|null $editing_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $editor
 */
class Page extends Model
{
    public const HOME = 'home';

    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'page', 'blocks' => '[]', 'rev' => 0, 'version' => 0, 'audience' => 'everyone', 'noindex' => false, 'open_when_closed' => false];

    protected function casts(): array
    {
        return [
            'blocks' => 'array', 'look' => 'array', 'live' => 'array', 'drawn' => 'array', 'waiting' => 'array', 'pictures' => 'array',
            'rev' => 'integer', 'version' => 'integer', 'group_id' => 'integer', 'noindex' => 'boolean', 'open_when_closed' => 'boolean', 'share_picture' => 'integer',
            'published_at' => 'datetime', 'publish_at' => 'datetime', 'unpublish_at' => 'datetime', 'editing_at' => 'datetime',
        ];
    }

    public function isHome(): bool
    {
        return $this->kind === self::HOME;
    }

    public function isLive(): bool
    {
        return $this->published_at !== null;
    }

    /** Something that was chosen in the Publish window: what waits for its date, or else what holds now. */
    public function chosen(string $key): mixed
    {
        return $this->waiting !== null && array_key_exists($key, $this->waiting) ? $this->waiting[$key] : $this->getAttribute($key);
    }

    public function url(): string
    {
        return $this->isHome() ? route('forumwright.home') : (($own = app(OwnAddress::class)->of($this->id)) !== null ? $own.($own === OwnAddress::origin($own) ? '/' : '') : url('/'.$this->slug));
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editing_by');
    }

    /** @return HasMany<PageVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class)->orderByDesc('id');
    }
}
