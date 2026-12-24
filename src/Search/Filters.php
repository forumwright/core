<?php

namespace Forumwright\Search;

use Forumwright\Models\Post;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What narrows a search. Tags, a group and "answered" are about the thread; who wrote it and when are about the very
 * thing that matched, a post or a reply.
 */
final readonly class Filters
{
    public const WHEN = ['day' => 1, 'week' => 7, 'month' => 31, 'year' => 365];

    private const MAX_TAGS = 10;

    private const PROLIFIC = 20000;

    /**
     * @param  list<int>  $tags  under any of these
     * @param  int|null  $author  0: someone who isn't here, so nothing matches
     */
    public function __construct(
        public array $tags = [],
        public ?int $author = null,
        public ?string $when = null,
        public ?int $group = null,
        public bool $answered = false,
        public string $by = '',
    ) {}

    /**
     * From the address bar.
     *
     * @param  Collection<int, Tag>  $tags  the ones they may see: asking for another finds nothing
     * @param  bool  $all  the group and answered filters too, which come with a search engine
     */
    public static function from(Request $request, Collection $tags, bool $all = false): self
    {
        $slugs = array_slice(array_filter((array) $request->query('tag', []), 'is_string'), 0, self::MAX_TAGS);
        $by = $request->query('by');
        $by = is_string($by) ? mb_substr(trim(ltrim(trim($by), '@')), 0, 60) : '';
        $when = $request->query('when');
        $group = $all ? $request->query('group') : null;

        return new self(
            $slugs === [] ? [] : ($tags->whereIn('slug', $slugs)->pluck('id')->values()->all() ?: [0]),
            $by === '' ? null : (int) User::query()->active()->where('handle', $by)->value('id'),
            is_string($when) && isset(self::WHEN[$when]) ? $when : null,
            is_string($group) && ctype_digit($group) && strlen($group) < 19 ? (int) $group : null,
            $all && $request->query('answered') === '1',
            $by,
        );
    }

    /** How many are on. */
    public function count(): int
    {
        return count($this->tags) + (int) ($this->author !== null) + (int) ($this->when !== null) + (int) ($this->group !== null) + (int) $this->answered;
    }

    /**
     * Whether these leave so few rows that a database should start from them, not from every match of a common word:
     * the last few weeks, or one member who hasn't written tens of thousands of replies.
     */
    public function narrow(): bool
    {
        return in_array($this->when, ['day', 'week', 'month'], true)
            || ($this->author !== null && ! DB::table('replies')->where('user_id', $this->author)->orderBy('id')->offset(self::PROLIFIC)->limit(1)->exists());
    }

    public function since(): ?Carbon
    {
        return $this->when === null ? null : now()->subDays(self::WHEN[$this->when]);
    }

    /**
     * The threads to look in.
     *
     * @param  Builder<Post>  $posts
     * @return Builder<Post>
     */
    public function threads(Builder $posts): Builder
    {
        return $posts
            ->when($this->tags !== [], fn (Builder $q) => $q->whereNull('posts.group_id')->whereIn('posts.id', DB::table('post_tag')->select('post_id')->whereIn('tag_id', $this->tags)))
            ->when($this->group !== null, fn (Builder $q) => $q->where('posts.group_id', $this->group))
            ->when($this->answered, fn (Builder $q) => $q->whereNotNull('posts.solved_reply_id'));
    }

    /**
     * Who wrote the matching post or reply, and when.
     *
     * @template T of QueryBuilder
     *
     * @param  T  $rows
     * @return T
     */
    public function written(QueryBuilder $rows, string $table): QueryBuilder
    {
        if ($this->author !== null) {
            $rows->where($table.'.user_id', $this->author);
        }
        if ($this->when !== null) {
            $rows->where($table.'.created_at', '>=', $this->since());
        }

        return $rows;
    }
}
