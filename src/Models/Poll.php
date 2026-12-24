<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $post_id
 * @property string $question
 * @property int $max_choices
 * @property bool $public_votes
 * @property Carbon|null $ends_at
 * @property int $voters_count
 * @property-read Collection<int, PollOption> $options
 * @property-read Post $post
 */
final class Poll extends Model
{
    public const MAX_OPTIONS = 10;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['max_choices' => 'integer', 'public_votes' => 'boolean', 'ends_at' => 'datetime', 'voters_count' => 'integer'];
    }

    /** @return HasMany<PollOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class)->orderBy('position');
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function ended(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }
}
