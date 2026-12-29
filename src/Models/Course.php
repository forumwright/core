<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A course: modules of lessons, with its own hidden private group (group_id) for enrolment and lesson talk.
 *
 * @property int $id
 * @property int|null $group_id
 * @property string $slug
 * @property string $title
 * @property string|null $pitch
 * @property string|null $description
 * @property list<string>|null $outcomes
 * @property string|null $cover_path
 * @property string $color
 * @property string $status draft | published | deleted
 * @property string $access open | group | paid
 * @property int|null $access_group_id members of this group learn it (a paid group's members too)
 * @property int|null $price_amount Pro: a one-off price, smallest unit of the currency
 * @property string|null $price_currency
 * @property int|null $created_by
 * @property int $lessons_count
 * @property int $minutes_total
 * @property int $students_count
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Course extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const OPEN = 'open';

    public const GROUP = 'group';

    public const PAID = 'paid';

    /**
     * Deleted: only the emptied row is left, with the title, for what was sold, certificates and old links. Nothing finds
     * it but who asks for it by name (withoutGlobalScope).
     */
    public const DELETED = 'deleted';

    protected static function booted(): void
    {
        self::addGlobalScope(self::DELETED, fn (Builder $q) => $q->where($q->qualifyColumn('status'), '!=', self::DELETED));
    }

    /** An old link to a deleted course says so, if the course was ever out. */
    public function resolveRouteBinding($value, $field = null)
    {
        $course = parent::resolveRouteBinding($value, $field);
        if ($course === null && self::query()->withoutGlobalScope(self::DELETED)->where('slug', (string) $value)->where('status', self::DELETED)->whereNotNull('published_at')->exists()) {
            throw new HttpResponseException(response()->view('forumwright::courses.gone', status: 410));
        }

        return $course;
    }

    protected $attributes = ['color' => '#2b59c3', 'status' => 'draft', 'access' => 'open', 'lessons_count' => 0, 'minutes_total' => 0, 'students_count' => 0, 'open_when_closed' => false];

    protected $fillable = ['title', 'slug', 'pitch', 'description', 'outcomes', 'color', 'status', 'access', 'access_group_id', 'price_amount', 'price_currency', 'created_by'];

    protected function casts(): array
    {
        return ['outcomes' => 'array', 'published_at' => 'datetime', 'lessons_count' => 'integer', 'minutes_total' => 'integer', 'students_count' => 'integer', 'open_when_closed' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function accessGroup(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'access_group_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CourseModule, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(CourseModule::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<CourseLesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(CourseLesson::class);
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    /** Unpublished after it was out: closed to new students, and still there for the ones it has. */
    public function isClosed(): bool
    {
        return ! $this->isPublished() && $this->published_at !== null;
    }

    public function url(): string
    {
        return route('forumwright.courses.show', $this->slug);
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** The one-off price, like "$49" or "€19.50"; null when the course isn't sold. */
    public function priceLabel(): ?string
    {
        if ($this->access !== self::PAID || ! $this->price_amount) {
            return null;
        }
        $symbol = ['usd' => '$', 'eur' => '€', 'gbp' => '£', 'cad' => 'CA$', 'aud' => 'A$', 'nzd' => 'NZ$'][(string) $this->price_currency] ?? strtoupper((string) $this->price_currency).' ';

        return $symbol.number_format($this->price_amount / 100, $this->price_amount % 100 === 0 ? 0 : 2);
    }

    public function length(): string
    {
        $m = $this->minutes_total;

        return $m >= 60 ? intdiv($m, 60).' h'.($m % 60 ? ' '.($m % 60).' min' : '') : $m.' min';
    }
}
