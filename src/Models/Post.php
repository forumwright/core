<?php

namespace Forumwright\Models;

use Forumwright\Content\RichText;
use Forumwright\Courses\Courses;
use Forumwright\Models\Concerns\FromElsewhere;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A post in a group (a quick share or a thread with a title), or a discussion in the open forum: a thread
 * with no group, filed under tags.
 *
 * @property int $id
 * @property int|null $group_id
 * @property int|null $prefix_id
 * @property int|null $user_id
 * @property string $kind post | thread
 * @property string|null $title
 * @property string $body
 * @property string|null $search_text
 * @property string|null $flair
 * @property int $score
 * @property array<string, mixed>|null $reaction_counts kept by Reactions
 * @property int $replies_count
 * @property float $hot_rank
 * @property Carbon|null $last_reply_at
 * @property int|null $solved_reply_id
 * @property int|null $main_tag_id a discussion's main tag (post_tag has it too): what lists filter on
 * @property Carbon|null $pinned_at
 * @property bool $pinned kept in step with pinned_at, so a list can walk an index
 * @property bool $has_poll
 * @property-read Poll|null $poll
 * @property Carbon|null $decided_at set by Forumwright Pro when a decision is recorded
 * @property Carbon|null $locked_at
 * @property bool $by_email sent from the author's inbox
 * @property Carbon|null $hidden_at
 * @property string|null $hidden_reason
 * @property Carbon|null $held_at set while it has yet to be approved, even if removed since
 * @property Carbon|null $edited_at
 * @property int|null $edited_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $fed_reach followers elsewhere it went to, counted when it was sent
 * @property string|null $fed_object where it came from, if it arrived from another server
 */
class Post extends Model
{
    use FromElsewhere;

    public const THREAD = 'thread';

    public const SHARE = 'post';

    /** What a title becomes when its author deletes the post. Shown in the reader's language, see title(). */
    public const DELETED = 'Deleted discussion';

    /** Why it's hidden, when whoever wrote it deleted it (also on a reply). */
    public const BY_AUTHOR = 'deleted by author';

    public const FLAIRS = ['question', 'critique', 'discussion', 'event'];

    protected $fillable = ['group_id', 'user_id', 'kind', 'title', 'body', 'flair', 'prefix_id'];

    protected $attributes = ['score' => 0, 'replies_count' => 0, 'hot_rank' => 0, 'kind' => 'post'];

    /** The plain-text copy search reads, kept in step with the body on every save. */
    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if ($m->isDirty('body') || $m->search_text === null) {
                $m->search_text = RichText::forSearch((string) $m->body);
            }
            if ($m->isDirty('pinned_at')) {
                $m->pinned = $m->pinned_at !== null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'score' => 'integer', 'replies_count' => 'integer', 'fed_reach' => 'integer', 'hot_rank' => 'float',
            'last_reply_at' => 'datetime', 'pinned_at' => 'datetime', 'decided_at' => 'datetime', 'has_poll' => 'boolean', 'pinned' => 'boolean', 'locked_at' => 'datetime',
            'hidden_at' => 'datetime', 'held_at' => 'datetime', 'edited_at' => 'datetime', 'by_email' => 'boolean', 'reaction_counts' => 'array',
        ];
    }

    /**
     * Discussions under any of these tags. The main tag is on the post and is most of them; asked apart from the
     * other tags, the list keeps walking its index.
     *
     * @param  Builder<self>  $q
     * @param  list<int>  $tags
     */
    #[Scope]
    protected function filedUnder(Builder $q, array $tags): void
    {
        $q->where(fn (Builder $w) => $w->whereIn('main_tag_id', $tags)
            ->orWhereIn('id', DB::table('post_tag')->select('post_id')->where('is_primary', false)->whereIn('tag_id', $tags)));
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class)->withoutGlobalScope(Group::GOING); // a post in one that's being deleted isn't a discussion
    }

    /** @return BelongsToMany<Tag, $this> main tag first */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'post_tag')->withPivot('is_primary')->orderByPivot('is_primary', 'desc')->orderBy('name');
    }

    /** @return BelongsTo<Prefix, $this> */
    public function prefix(): BelongsTo
    {
        return $this->belongsTo(Prefix::class);
    }

    /** @return HasOne<Poll, $this> */
    public function poll(): HasOne
    {
        return $this->hasOne(Poll::class);
    }

    public function isDiscussion(): bool
    {
        return $this->group_id === null;
    }

    /** The discussion's main tag (it decides who can see and reply); null for a group post. */
    public function primaryTag(): ?Tag
    {
        if (! $this->isDiscussion()) {
            return null;
        }
        $tags = $this->relationLoaded('tags') ? $this->tags : $this->tags()->get();

        return $tags->first(fn (Tag $t) => (bool) $t->getRelationValue('pivot')?->is_primary) ?? $tags->first();
    }

    /** @return HasMany<Reply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(Reply::class);
    }

    /** @return HasMany<PostImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(PostImage::class)->orderBy('position');
    }

    public function isThread(): bool
    {
        return $this->kind === self::THREAD;
    }

    /** @return Attribute<string|null, string|null> */
    protected function title(): Attribute
    {
        return Attribute::get(fn (?string $title, array $row): ?string => $title !== null && ($title === self::DELETED || ($row['hidden_reason'] ?? null) === 'deleted by author')
            ? (string) __('forumwright::groups.deleted_discussion') : $title);
    }

    /** "How hard can I push HP5 indoors" → how-hard-can-i-push-hp5-indoors: for the address only; the id is what's looked up. */
    public function slug(): string
    {
        // The same address in every language.
        $row = $this->getAttributes();
        if (($row['title'] ?? null) === self::DELETED || ($row['hidden_reason'] ?? null) === 'deleted by author') {
            return ($row['title'] ?? null) === null ? 'post' : Str::slug(self::DELETED);
        }
        $text = $this->title ?: Str::words(RichText::plain($this->body), 8, '');

        return Str::slug(Str::limit($text, 60, '')) ?: 'post';
    }

    public function url(): string
    {
        if ($this->isDiscussion()) {
            return route('forumwright.discussions.show', $this->id.'-'.$this->slug());
        }

        // A lesson's questions live in the course's hidden group: their address is the lesson.
        if (($lesson = $this->courseLesson()) !== null && $lesson->course !== null) {
            return $lesson->url($lesson->course);
        }

        return route('forumwright.posts.show', ['group' => $this->groupSlug(), 'post' => $this->id.'-'.$this->slug()]);
    }

    /** The course lesson this thread holds the questions of, or null (only threads in a course's own group). */
    public function courseLesson(): ?CourseLesson
    {
        if ($this->group_id === null) {
            return null;
        }
        // The same relation the address uses anyway (groupSlug), so this adds no query for ordinary group threads.
        $courseId = $this->group?->course_id;

        return $courseId ? Courses::lessonForThread($this) : null;
    }

    public function replyUrl(): string
    {
        return $this->isDiscussion() ? route('forumwright.discussions.reply', $this->id) : route('forumwright.posts.reply', ['group' => $this->groupSlug(), 'post' => $this->id]);
    }

    public function actUrl(): string
    {
        return $this->isDiscussion() ? route('forumwright.discussions.act', $this->id) : route('forumwright.posts.act', ['group' => $this->groupSlug(), 'post' => $this->id]);
    }

    /** How many of its pictures its card in a list shows: the first two of a discussion, the first three of a group's post. */
    public function picturesOnCard(): int
    {
        return $this->isDiscussion() ? 2 : 3;
    }

    public function imageUrl(int $imageId): string
    {
        return $this->isDiscussion() ? route('forumwright.discussions.image', $imageId) : route('forumwright.posts.image', ['group' => $this->groupSlug(), 'image' => $imageId]);
    }

    private function groupSlug(): string
    {
        return (string) ($this->group->slug ?? $this->group()->value('slug'));
    }

    /**
     * Hot = upvotes against age: score / (hours + 2)^1.5, so a new post with a few votes rises and an old
     * one sinks, whatever it once had. Recalculated on every vote and reply, and hourly for recent posts.
     */
    public static function hotRank(int $score, ?\DateTimeInterface $createdAt): float
    {
        $hours = $createdAt ? max(0, (time() - $createdAt->getTimestamp()) / 3600) : 0;

        return round(($score + 1) / pow($hours + 2, 1.5), 8);
    }
}
