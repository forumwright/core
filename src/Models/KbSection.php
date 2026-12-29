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
 * @property bool $comes_last below the others in search, unless someone uses one of its words
 * @property list<string>|null $lift_words those words and phrases; kept while the switch is off
 * @property list<int>|null $counts_in tags where the AI helper uses it like any other section; one that's gone is no tag
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class KbSection extends Model implements HasPermissionScope
{
    /** Addresses under /kb that aren't sections. */
    public const RESERVED = ['write', 'search'];

    /** Languages that don't put a space between words. */
    private const NO_SPACES = '[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]';

    protected $fillable = ['parent_id', 'slug', 'name', 'description', 'icon', 'color', 'position', 'comes_last', 'lift_words', 'counts_in'];

    protected $attributes = ['parent_id' => null, 'description' => null, 'icon' => 'book', 'color' => '#2b59c3', 'position' => 0, 'comes_last' => false, 'lift_words' => null, 'counts_in' => null];

    protected static function booted(): void
    {
        self::saved(fn () => app(Articles::class)->flush());
        self::deleted(fn () => app(Articles::class)->flush());
    }

    protected function casts(): array
    {
        return ['parent_id' => 'integer', 'position' => 'integer', 'comes_last' => 'boolean', 'lift_words' => 'array', 'counts_in' => 'array'];
    }

    /** Whether one of its words is in a question: as a whole word or the start of one, a phrase with its words together. */
    public function liftedBy(string $text): bool
    {
        $plain = fn (string $s): string => str_replace('’', "'", $s);
        $words = array_map(function (string $word) use ($plain): string {
            $one = implode('\s+', array_map(fn (string $w): string => preg_quote($w, '/'), preg_split('/\s+/u', trim($plain($word))) ?: []));

            // A word that starts with a sign, or is in a language without spaces, may stand right after a letter.
            return preg_match('/^(?!'.self::NO_SPACES.')[\p{L}\p{N}]/u', $word) === 1 ? '(?:(?<![\p{L}\p{N}])|(?<='.self::NO_SPACES.'))'.$one : $one;
        }, $this->lift_words ?? []);

        return $words !== [] && preg_match('/'.implode('|', $words).'/iu', $plain($text)) === 1;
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
