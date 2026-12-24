<?php

namespace Forumwright\Models;

use Forumwright\Content\CodeColors;
use Forumwright\Content\RichText;
use Forumwright\Search\ArticlesChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An article: what readers see in its own columns, and what a writer is working on beside it in `draft`.
 *
 * @property int $id
 * @property int $section_id
 * @property int $position
 * @property string $title
 * @property string|null $summary
 * @property string|null $body
 * @property string|null $shown the body with colors in its code, when it has any (read it with forReaders)
 * @property string|null $shown_of
 * @property string|null $words the summary and the text without HTML, for search
 * @property int|null $minutes
 * @property string|null $needs
 * @property int|null $user_id
 * @property array{title: string, summary: string|null, body: string, section_id: int, minutes: int|null, needs: string|null}|null $draft
 * @property int $draft_rev
 * @property int|null $draft_by
 * @property Carbon|null $draft_at
 * @property Carbon|null $published_at
 * @property Carbon|null $changed_at
 * @property string|null $checked_version
 * @property int $helpful_yes
 * @property int $helpful_no
 * @property string|null $attention source | erased
 * @property Carbon|null $withheld_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class KbArticle extends Model
{
    /** A post its words came from was taken down. */
    public const SOURCE = 'source';

    /** Someone whose words are in it erased their account and asked for them to go. */
    public const ERASED = 'erased';

    /** What a writer fills in, in the draft and in the article itself. */
    public const TEXT = ['title', 'summary', 'body', 'minutes', 'needs'];

    protected $fillable = ['section_id', 'position', 'title', 'user_id'];

    protected $attributes = [
        'position' => 0, 'title' => '', 'summary' => null, 'body' => null, 'shown' => null, 'shown_of' => null, 'words' => null, 'minutes' => null, 'needs' => null, 'user_id' => null, 'draft' => null, 'draft_rev' => 0, 'draft_by' => null,
        'draft_at' => null, 'published_at' => null, 'changed_at' => null, 'checked_version' => null, 'helpful_yes' => 0, 'helpful_no' => 0, 'attention' => null, 'withheld_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'section_id' => 'integer', 'position' => 'integer', 'minutes' => 'integer', 'user_id' => 'integer', 'draft' => 'array', 'draft_rev' => 'integer', 'draft_at' => 'datetime',
            'published_at' => 'datetime', 'changed_at' => 'datetime', 'withheld_at' => 'datetime', 'helpful_yes' => 'integer', 'helpful_no' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<KbVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(KbVersion::class, 'article_id')->orderByDesc('number');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * New text for readers, with its colored copy and its words for search. Whatever changes the body of an article writes
     * this, so they never part.
     *
     * @return array{body: string, words: string, shown: string|null, shown_of: string|null}
     */
    public static function text(string $body, ?string $summary): array
    {
        $shown = CodeColors::add($body);

        return ['body' => $body, 'words' => self::words($body, $summary)] + ($shown === $body ? ['shown' => null, 'shown_of' => null] : ['shown' => $shown, 'shown_of' => self::stamp($body)]);
    }

    public static function words(string $body, ?string $summary): string
    {
        // A table's cells and a step's heading touch once the tags are gone.
        return trim($summary.' '.RichText::plain((string) preg_replace('~</(?:td|th|tr|aside|ol|ul)>~i', ' ', $body)));
    }

    /** Readers get something else now: search is told once it's saved. */
    public static function changed(int ...$ids): void
    {
        if ($ids !== []) {
            DB::afterCommit(fn () => event(new ArticlesChanged(array_values($ids))));
        }
    }

    /** The colored copy when it was made from exactly this text by today's colors, otherwise the text itself. */
    public function forReaders(): string
    {
        $body = (string) $this->body;

        return $this->shown !== null && $this->shown_of === self::stamp($body) ? $this->shown : $body;
    }

    private static function stamp(string $body): string
    {
        return sha1(CodeColors::VERSION.' '.$body);
    }

    /** How long ago, in words: "0 seconds ago" is no way to say it. */
    public static function ago(?Carbon $at): string
    {
        return $at === null ? '' : ($at->diffInSeconds(now()) < 60 ? __('forumwright::knowledge.moment') : $at->diffForHumans());
    }

    /** The number keeps old links working after a new title. */
    public function url(): string
    {
        return self::address($this->id, $this->title);
    }

    public static function address(int $id, string $title): string
    {
        return route('forumwright.kb.article', rtrim($id.'-'.Str::limit(Str::slug($title), 80, ''), '-'));
    }
}
