<?php

namespace Forumwright\Search;

use Forumwright\Forum\Visible;
use Forumwright\Members\Mutes;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

/**
 * Search, on the database's own full-text index (MariaDB/MySQL and PostgreSQL), so it's fast without a search
 * server to run. Posts and discussions match on their title and text or on any of their replies; every word must
 * match (as a prefix, so "phot" finds "photos"). Results only ever come from what the viewer may see.
 *
 * A site with a search engine (Forumwright Pro) asks that instead. It answers with ids, for the places this viewer may
 * read; the database then checks each one again, because an index can be a minute behind. When the engine can't answer,
 * the database does, and nobody notices.
 *
 * Articles of the knowledge base come along in the same request, as a list of their own: never mixed into the posts.
 */
final class Search
{
    public const PER_PAGE = 20;

    public const TYPES = ['all', 'discussions', 'posts', 'people', 'groups'];

    /** PostgreSQL's expression indexes (the migration creates them; the queries below use the same expressions). */
    public const PG_INDEXES = [
        'posts_search_index' => ['posts', "to_tsvector('english', coalesce(title, '') || ' ' || coalesce(search_text, ''))"],
        'replies_search_index' => ['replies', "to_tsvector('english', coalesce(search_text, ''))"],
    ];

    private const MAX_TERMS = 8;

    /** information_schema.innodb_ft_default_stopword, without the ones under three letters */
    private const NOT_KEPT = ['about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'und', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'www'];

    /** The most matches looked at in posts, and again in replies. */
    private const MOST = 1000;

    /** What an engine is asked for first: ten pages. Two common words cost it 10 ms this way, and 300 ms for MOST. */
    private const FIRST = 200;

    /** There were more matches than it looked at, so the total is "at least". */
    public bool $more = false;

    /** What the search was put right to ("tripod" for "tripdo"), when an engine did that. */
    public ?string $corrected = null;

    /** @var list<int> the articles found beside the posts, best first: this viewer may read every one */
    public array $articles = [];

    /** @var list<int>|null what an engine found; null when the database searched */
    private ?array $ids = null;

    /** @var list<string> the file names and addresses in what was asked, for an engine */
    private array $names = [];

    /** @var array<int, int> post => the reply that matched, where an engine said so */
    private array $matched = [];

    /** @var array<int, array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>}> per viewer, for this request */
    private array $seen = [];

    public function __construct(private readonly Visible $visible, private readonly Mutes $mutes, private readonly ?Engine $engine = null, private readonly ?ArticleSource $source = null) {}

    /** @return list<string> the words searched for: letters and digits only, at most eight, two letters or more */
    public static function terms(string $q): array
    {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', mb_strtolower($q), $m);

        return array_slice(array_values(array_unique($m[0])), 0, self::MAX_TERMS);
    }

    /**
     * What was typed as one thing: a file name, an address, a version. "docker-compose.yml" is "docker compose yml" here,
     * the way an engine gets the texts. Not "don't": that's a word.
     *
     * @return list<string>
     */
    public static function names(string $q): array
    {
        preg_match_all('/[\p{L}\p{N}\p{M}]+(?:[^\p{L}\p{N}\p{M}\s\'’]+[\p{L}\p{N}\p{M}]+)+/u', mb_substr(mb_strtolower($q), 0, 300), $m);

        return array_slice(array_values(array_unique(array_map(self::split(...), $m[0]))), 0, 3);
    }

    /** A text for an engine, split at every sign like terms() splits what's typed. Left to itself each engine has rules of its own, and keeps "php.ini" in one piece. */
    public static function split(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}\p{M}]+/u', ' ', mb_scrub($text)));
    }

    /**
     * Discussions and group posts matching every word, in the title, the text or a reply.
     *
     * @param  bool  $exact  as typed: never put a word right
     * @param  int  $articles  how many articles to look for as well, for $this->articles
     * @return LengthAwarePaginator<int, Post>
     */
    public function posts(string $q, ?User $viewer, string $type = 'all', string $sort = 'best', int $page = 1, ?Filters $filters = null, bool $exact = false, int $articles = 0): ?LengthAwarePaginator
    {
        $terms = self::terms($q);
        if ($terms === []) {
            return null;
        }
        $filters ??= new Filters;
        $seen = $this->seen($viewer);
        $threads = $this->threads(clone $seen['posts'], $type, $filters);
        $ids = $page > 5 ? null : $this->ask($q, $seen, $threads, $viewer, $type, $sort, $filters, self::FIRST, $exact, $articles);
        if ($page > 5 || ($ids !== null && $this->more && count($ids) < self::FIRST / 2)) { // further down, or a few long threads took every place
            $ids = $this->ask($q, $seen, $threads, $viewer, $type, $sort, $filters, self::MOST, $exact, $ids === null ? $articles : null) ?? $ids;
        }
        if ($ids !== null) {
            $this->ids = $ids;
            $here = array_slice($ids, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

            return (new LengthAwarePaginator($this->inOrder($here, $seen), count($ids), self::PER_PAGE, $page, ['path' => Paginator::resolveCurrentPath()]))->withQueryString();
        }
        $this->articles = $articles > 0 && $this->source !== null ? $this->source->search($terms, $viewer, $articles, $this->source->last($q)) : [];
        $narrow = DB::getDriverName() !== 'pgsql' && $filters->narrow(); // PostgreSQL works this out by itself
        [$postMatch, $postBind] = $this->match('posts', $terms, $narrow);
        [$replyMatch, $replyBind] = $this->match('replies', $terms, $narrow);
        // Each index is asked on its own (asked together, the database reads every post there is), for its best MOST
        // matches: a word that's everywhere costs no more than a rare one.
        $own = $this->ordered($filters->written(clone $threads, 'posts')->whereRaw($postMatch, $postBind), $sort, $terms)->limit(self::MOST)->pluck('posts.id')->all();
        $answers = $this->replies($threads, $viewer, $filters)->whereRaw($replyMatch, $replyBind)
            ->when($sort === 'new', fn (QueryBuilder $r) => $r->orderByDesc('id')) // sorting reads every match, so only when asked for
            ->limit(self::MOST)->pluck('post_id')->all();
        $this->more = count($own) === self::MOST || count($answers) === self::MOST;

        return $this->ordered(Post::query()->whereIn('posts.id', array_values(array_unique(array_map('intval', [...$own, ...$answers])))), $sort, $terms)->with($this->shown($seen))
            ->paginate(self::PER_PAGE, ['posts.*'], 'page', $page)->withQueryString();
    }

    /**
     * Articles only, best first.
     *
     * @return list<int>
     */
    public function articles(string $q, ?User $viewer, int $limit, bool $exact = false): array
    {
        $terms = self::terms($q);
        $this->articles = [];
        if ($terms !== [] && $this->source !== null && $this->ask($q, null, null, $viewer, 'all', 'best', new Filters, 0, $exact, $limit) === null) {
            $this->articles = $this->source->search($terms, $viewer, $limit, $this->source->last($q));
        }

        return $this->articles;
    }

    /**
     * Whatever has any of these words, best first: for a whole question, by something that reads the matches itself. The
     * viewer sees the same as in posts(). Never for a page: a word that's everywhere is looked up too.
     *
     * @param  int  $articles  how many articles to look for as well, for $this->articles
     * @param  list<string>  $without  sections of articles to leave out: "k3"
     * @return list<string> "p12" is a post, "r34" a reply
     */
    public function anyOf(string $q, ?User $viewer, int $limit, int $articles = 0, array $without = []): array
    {
        $terms = AnyWord::terms($q);
        $this->names = self::names($q);
        $this->articles = [];
        if ($terms === []) {
            return [];
        }
        $filters = new Filters;
        $seen = $limit > 0 ? $this->seen($viewer) : null;
        $threads = $seen === null ? null : clone $seen['posts'];
        if ($this->engine !== null && $this->engine->ready()) {
            $places = $articles > 0 && $this->source !== null ? array_values(array_diff($this->source->places($viewer), $without)) : [];
            $cut = array_map(AnyWord::cut(...), $terms);
            // More than are asked for: some may have moved out of sight since they were indexed.
            $posts = $seen === null ? null : $this->aboutPosts($cut, $seen, $viewer, 'all', 'best', $filters, $limit * 4)?->any();
            $about = $places === [] ? null : (new Asked($cut, $places, $filters, limit: $articles * 4, names: $this->names))->any();
            $asked = array_values(array_filter([$posts, $about]));
            if ($asked === []) {
                return []; // nowhere they may look
            }
            $found = $this->engine->find(...$asked);
            if ($found !== null) {
                $this->articles = $about === null ? [] : $this->readable(end($found)->ids, $viewer, $articles);

                return $posts === null ? [] : array_slice(array_keys($this->standing($found[0]->ids, $threads, $viewer, $filters)), 0, $limit);
            }
        }
        $this->articles = $articles > 0 && $this->source !== null ? $this->source->searchAny($terms, $viewer, $articles, $without) : [];
        if ($threads === null) {
            return [];
        }
        $with = function (QueryBuilder $rows, string $table, ?string $term): QueryBuilder {
            [$match, $bind] = $term === null ? ['1 = 1', []] : $this->match($table, [$term]);

            return $rows->whereRaw($match, $bind)->select($table.'.id');
        };
        $posts = $replies = [];
        foreach (AnyWord::rank($terms, fn (?string $t) => $with((clone $threads)->toBase(), 'posts', $t), fn (array $ids): array => Post::query()->whereIn('id', $ids)->pluck('title', 'id')->map(fn ($t) => (string) $t)->all()) as $id => $s) {
            $posts['p'.$id] = $s;
        }
        // The title is what a reply answers, so it counts for that as well.
        $answers = fn (array $ids): array => DB::table('replies')->join('posts', 'posts.id', '=', 'replies.post_id')->whereIn('replies.id', $ids)->pluck('posts.title', 'replies.id')->map(fn ($t) => (string) $t)->all();
        foreach (AnyWord::rank($terms, fn (?string $t) => $with($this->replies($threads, $viewer, $filters), 'replies', $t), $answers) as $id => $s) {
            $replies['r'.$id] = $s;
        }
        // Half of the places for each, as far as there are any: a post has all of the question more often than its answer does.
        $half = intdiv($limit, 2);
        $score = array_slice($posts, 0, max($limit - $half, $limit - count($replies))) + array_slice($replies, 0, max($half, $limit - count($posts)));
        arsort($score);

        return array_slice(array_keys($score), 0, $limit);
    }

    /**
     * The first few matches while someone is still typing. Only with an engine: the database is asked once they press
     * Enter. It checks a handful of ids, never a thousand.
     *
     * @return Collection<int, Post>|null null when there is no engine to ask
     */
    public function quick(string $q, ?User $viewer, int $count = 5, int $articles = 0): ?Collection
    {
        $terms = self::terms($q);
        if ($terms === [] || $this->engine === null || ! $this->engine->ready()) {
            return null;
        }
        $seen = $this->seen($viewer);
        $ids = $this->ask($q, $seen, $seen['posts'], $viewer, 'all', 'best', new Filters, $count * 4, false, $articles);

        return $ids === null ? null : $this->inOrder(array_slice($ids, 0, $count), $seen);
    }

    /** Members get the group and answered filters: the site has a search engine. */
    public function hasEngine(): bool
    {
        return $this->engine !== null && $this->engine->connected();
    }

    /**
     * The groups to pick from in the filters: their own first, then the biggest they may read.
     *
     * @return Collection<int, Group>
     */
    public function groupChoices(?User $viewer, ?int $picked = null): Collection
    {
        $seen = $this->seen($viewer);

        return $seen['groups']->sortBy(fn (Group $g) => [$g->id === $picked ? 0 : 1, in_array($g->id, $seen['memberOf'], true) ? 0 : 1, -$g->members_count])->take(100)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** @return array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>} */
    private function seen(?User $viewer): array
    {
        return $this->seen[(int) $viewer?->id] ??= $this->visible->for($viewer);
    }

    /**
     * @param  Builder<Post>  $posts
     * @return Builder<Post>
     */
    private function threads(Builder $posts, string $type, Filters $filters): Builder
    {
        return $filters->threads($posts
            ->when($type === 'discussions', fn (Builder $b) => $b->whereNull('posts.group_id'))
            ->when($type === 'posts', fn (Builder $b) => $b->whereNotNull('posts.group_id')));
    }

    /**
     * Replies the viewer may see: shown, in a thread they can open, and not by someone they muted.
     *
     * @param  Builder<Post>  $threads
     */
    private function replies(Builder $threads, ?User $viewer, Filters $filters): QueryBuilder
    {
        $muted = array_map('intval', $this->mutes->of($viewer)['person']);

        return $filters->written(DB::table('replies'), 'replies')->whereNull('hidden_at')
            ->when($muted !== [], fn (QueryBuilder $r) => $r->where(fn (QueryBuilder $w) => $w->whereNull('user_id')->orWhereNotIn('user_id', $muted)))
            ->whereIn('post_id', (clone $threads)->select('posts.id')->toBase());
    }

    /**
     * Ask the engine, and check what it says. The exact words first; typing mistakes are only forgiven when those find
     * nothing. Null: no engine, or it couldn't answer.
     *
     * @param  string  $q  as typed
     * @param  array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>}|null  $seen
     * @param  Builder<Post>|null  $threads  null: no posts, articles only
     * @param  int|null  $articles  how many; null: they are known already
     * @return list<int>|null post ids, in order
     */
    private function ask(string $q, ?array $seen, ?Builder $threads, ?User $viewer, string $type, string $sort, Filters $filters, int $limit, bool $exact, ?int $articles): ?array
    {
        if ($articles !== null) {
            $this->articles = [];
        }
        if ($this->engine === null || ! $this->engine->ready()) {
            return null;
        }
        $terms = self::terms($q);
        $this->names = self::names($q);
        $posts = $seen === null ? null : $this->aboutPosts($terms, $seen, $viewer, $type, $sort, $filters, $limit);
        $places = (int) $articles > 0 && $this->source !== null ? $this->source->places($viewer) : [];
        // Sections that come last are asked about apart, after the others: an engine has one order for all it finds.
        $last = $places === [] ? [] : array_values(array_intersect($places, $this->source->last($q)));
        // More than are shown: some may have moved out of sight since they were indexed.
        $about = array_map(fn (array $in): Asked => new Asked($terms, $in, new Filters, limit: $articles * 4, names: $this->names), array_values(array_filter([array_values(array_diff($places, $last)), $last])));
        $asked = [...array_filter([$posts]), ...$about];
        if ($asked === []) {
            return []; // nowhere they may look
        }
        foreach ($exact ? [false] : [false, true] as $loose) {
            $found = $this->engine->find(...($loose ? array_map(fn (Asked $a): Asked => $a->loosely(), $asked) : $asked));
            if ($found === null) {
                return null;
            }
            $ids = $posts === null || $threads === null ? [] : $this->check($found[0]->ids, $threads, $viewer, $filters);
            if ($articles !== null) {
                $this->articles = $this->readable(array_merge(...array_map(fn (Found $f): array => $f->ids, array_slice($found, $posts === null ? 0 : 1))), $viewer, $articles);
            }
            if ($ids !== [] || ($about !== [] && $this->articles !== [])) {
                $this->more = $ids !== [] && $found[0]->more;
                if ($loose) {
                    $this->corrected = $this->putRight($terms, array_slice($ids, 0, self::PER_PAGE), $posts === null ? [] : $found[0]->ids, $viewer);
                }

                return $ids;
            }
        }

        return [];
    }

    /**
     * @param  list<string>  $terms
     * @param  array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>}  $seen
     */
    private function aboutPosts(array $terms, array $seen, ?User $viewer, string $type, string $sort, Filters $filters, int $limit): ?Asked
    {
        $muted = $this->mutes->of($viewer);
        $groups = $type === 'discussions' || $filters->tags !== [] ? [] : array_diff($seen['groups']->keys()->map(fn ($id) => (int) $id)->all(), array_map('intval', $muted['group']));
        $tags = $type === 'posts' || $filters->group !== null ? [] : $seen['tags'];
        if ($filters->group !== null) {
            $groups = array_intersect($groups, [$filters->group]);
        }
        $places = [...array_map(fn (int $id) => 'g'.$id, array_values($groups)), ...array_map(fn (int $id) => 't'.$id, $tags)];

        return $places === [] || $filters->author === 0 ? null : new Asked($terms, $places, $filters, $muted, $sort, $limit, names: $this->names);
    }

    /**
     * The second lock for articles, asked of the knowledge base.
     *
     * @param  list<string>  $found
     * @return list<int>
     */
    private function readable(array $found, ?User $viewer, int $most): array
    {
        $ids = array_map(fn (string $id): int => (int) substr($id, 1), $found);
        $ok = $ids === [] || $this->source === null ? [] : $this->source->readable($ids, $viewer);

        return array_slice(array_values(array_unique(array_intersect($ids, $ok))), 0, $most);
    }

    /**
     * The second lock: the same rules as the database search, asked of these ids. What was hidden, moved or made private
     * since it was indexed drops out here.
     *
     * @param  list<string>  $found
     * @param  Builder<Post>  $threads
     * @return list<int>
     */
    private function check(array $found, Builder $threads, ?User $viewer, Filters $filters): array
    {
        $ids = [];
        foreach ($this->standing($found, $threads, $viewer, $filters) as $id => $post) {
            if (! isset($ids[$post])) {
                $ids[$post] = true;
                if ($id[0] === 'r') {
                    $this->matched[$post] = (int) substr($id, 1);
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * @param  list<string>  $found
     * @param  Builder<Post>  $threads
     * @return array<string, int> what of it they may see now, in its order => the post it's in
     */
    private function standing(array $found, Builder $threads, ?User $viewer, Filters $filters): array
    {
        $posts = $replies = [];
        foreach ($found as $id) {
            $id[0] === 'p' ? $posts[] = (int) substr($id, 1) : $replies[] = (int) substr($id, 1);
        }
        $ok = $posts === [] ? [] : array_flip(array_map('intval', $filters->written(clone $threads, 'posts')->whereIn('posts.id', $posts)->pluck('posts.id')->all()));
        $in = $replies === [] ? [] : $this->replies($threads, $viewer, $filters)->whereIn('id', $replies)->pluck('post_id', 'id')->all();
        $out = [];
        foreach ($found as $id) {
            $n = (int) substr($id, 1);
            $post = $id[0] === 'p' ? (isset($ok[$n]) ? $n : null) : (isset($in[$n]) ? (int) $in[$n] : null);
            if ($post !== null) {
                $out[$id] = $post;
            }
        }

        return $out;
    }

    /**
     * What a result shows. A tag that's closed to them isn't named, also when it's only an extra on an open discussion.
     *
     * @param  array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>}  $seen
     * @return array<int|string, mixed>
     */
    private function shown(array $seen): array
    {
        return ['author:id,handle,display_name,avatar_path', 'group', 'tags' => fn ($q) => $q->whereIn('tags.id', $seen['tags']), 'prefix'];
    }

    /**
     * @param  list<int>  $ids
     * @param  array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>}  $seen
     * @return Collection<int, Post>
     */
    private function inOrder(array $ids, array $seen): Collection
    {
        $at = array_flip($ids);

        return $ids === [] ? new Collection : Post::query()->whereIn('id', $ids)->with($this->shown($seen))->get()->sortBy(fn (Post $p) => $at[$p->id])->values();
    }

    /**
     * What they meant, read from results they may see and nothing else: a suggestion never gives away a word that only
     * exists somewhere private.
     *
     * @param  list<string>  $terms
     * @param  list<int>  $ids
     * @param  list<string>  $found
     */
    private function putRight(array $terms, array $ids, array $found, ?User $viewer): ?string
    {
        $texts = Post::query()->whereIn('id', $ids)->get(['id', 'title', 'search_text'])->map(fn (Post $p) => $p->title.' '.mb_substr((string) $p->search_text, 0, 5000))->all();
        $replies = array_slice(array_map(fn (string $id) => (int) substr($id, 1), array_values(array_filter($found, fn (string $id) => $id[0] === 'r'))), 0, 50);
        $muted = array_map('intval', $this->mutes->of($viewer)['person']);
        $words = [];
        if ($replies !== []) {
            array_push($texts, ...array_map(fn ($t) => mb_substr((string) $t, 0, 5000), DB::table('replies')->whereIn('id', $replies)->whereIn('post_id', $ids)->whereNull('hidden_at')
                ->when($muted !== [], fn (QueryBuilder $r) => $r->where(fn (QueryBuilder $w) => $w->whereNull('user_id')->orWhereNotIn('user_id', $muted)))->pluck('search_text')->all()));
        }
        foreach ($this->articles === [] || $this->source === null ? [] : $this->source->documents($this->articles) as $d) {
            $texts[] = $d['title'].' '.mb_substr($d['body'], 0, 5000);
        }
        foreach ($texts as $text) {
            preg_match_all('/[\p{L}\p{N}]{2,}/u', mb_strtolower($text), $m);
            foreach (array_unique($m[0]) as $w) {
                $words[$w] = ($words[$w] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($terms as $term) {
            $best = $term;
            $score = 99.0;
            foreach ($words as $word => $n) {
                $word = (string) $word;
                if (str_starts_with($word, $term)) {
                    $best = $term;
                    break;
                }
                if (strlen($word) < 60 && ($far = self::apart($term, $word)) <= 2 && $far - $n / 1000 < $score) {
                    [$best, $score] = [$word, $far - $n / 1000];
                }
            }
            $out[] = $best;
        }

        return $out === $terms ? null : implode(' ', $out);
    }

    /** How many slips of a finger between two words; two letters swapped count as one. */
    private static function apart(string $a, string $b): int
    {
        $x = mb_str_split($a);
        $y = mb_str_split($b);
        if (abs(count($x) - count($y)) > 2) {
            return 3;
        }
        $d = [range(0, count($y))];
        foreach ($x as $i => $c) {
            $d[$i + 1] = [$i + 1];
            foreach ($y as $j => $e) {
                $d[$i + 1][$j + 1] = min($d[$i][$j + 1] + 1, $d[$i + 1][$j] + 1, $d[$i][$j] + ($c === $e ? 0 : 1));
                if ($i > 0 && $j > 0 && $c === $y[$j - 1] && $x[$i - 1] === $e) {
                    $d[$i + 1][$j + 1] = min($d[$i + 1][$j + 1], $d[$i - 1][$j - 1] + 1);
                }
            }
        }

        return $d[count($x)][count($y)];
    }

    /**
     * @param  Builder<Post>  $posts
     * @param  list<string>  $terms
     * @return Builder<Post>
     */
    private function ordered(Builder $posts, string $sort, array $terms): Builder
    {
        if ($sort === 'new') {
            return $posts->orderByDesc('posts.created_at')->orderByDesc('posts.id');
        }
        [$score, $bind] = $this->score($terms);

        return $posts->orderByRaw($score.' desc', $bind)->orderByDesc('posts.score')->orderByDesc('posts.id');
    }

    /**
     * People whose handle or name starts with what was typed (or with one of its words).
     *
     * @return Collection<int, User>
     */
    public function people(string $q, ?User $viewer): Collection
    {
        $q = trim(ltrim($q, '@'));
        if (mb_strlen($q) < 2 || preg_match('/[%_\\\\]/', $q)) {
            return new Collection;
        }
        $blocked = $viewer === null ? [] : DB::table('user_blocks')->where('blocker_id', $viewer->id)->pluck('blocked_id')
            ->merge(DB::table('user_blocks')->where('blocked_id', $viewer->id)->pluck('blocker_id'))->all();

        return User::query()->active()->fromHere()->arrived()
            ->when($blocked !== [], fn ($w) => $w->whereNotIn('id', $blocked))
            ->where(fn ($w) => $w->whereLike('handle', $q.'%')->orWhereLike('display_name', $q.'%'))
            ->orderByDesc('followers_count')->orderBy('handle')->limit(self::PER_PAGE)
            ->get(['id', 'handle', 'display_name', 'avatar_path', 'bio', 'followers_count']);
    }

    /**
     * Groups the viewer may open whose name starts with what was typed.
     *
     * @return Collection<int, Group>
     */
    public function groups(string $q, ?User $viewer): Collection
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return new Collection;
        }
        $needle = mb_strtolower($q);

        return $this->seen($viewer)['groups']
            ->filter(fn (Group $g) => str_starts_with(mb_strtolower($g->name), $needle) || str_contains(mb_strtolower(' '.$g->name), ' '.$needle))
            ->take(self::PER_PAGE)->values();
    }

    /**
     * A taste of the text around the first match, safe HTML with the words marked.
     *
     * @param  list<string>  $terms
     */
    public static function snippet(string $text, array $terms, int $length = 220): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        // From where "camera" is, not from the first "the".
        $at = [];
        foreach ([self::kept($terms), $terms] as $some) {
            $at = $at ?: array_filter(array_map(fn (string $t): int|false => mb_stripos($text, $t), $some), is_int(...));
        }
        $start = $at === [] ? 0 : max(0, min($at) - 60);
        $cut = mb_substr($text, $start, $length);
        // All at once, before anything is HTML: one after the other, "my mark" would find itself in the marks.
        // Short ones only where a word starts: not the "on" in "question".
        usort($terms, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $words = array_map(fn (string $t): string => (preg_match('/^[\p{Latin}\p{Greek}\p{Cyrillic}\p{N}]{1,3}$/u', $t) === 1 ? '(?<![\p{L}\p{N}])' : '').preg_quote($t, '/'), $terms);
        $parts = $words === [] ? [$cut] : (preg_split('/('.implode('|', $words).')/iu', $cut, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$cut]);
        $out = '';
        foreach ($parts as $n => $part) {
            $out .= $n % 2 === 1 ? '<mark>'.e($part).'</mark>' : e($part);
        }

        return ($start > 0 ? '…' : '').$out.(mb_strlen($text) > $start + $length ? '…' : '');
    }

    /**
     * The text each result's snippet comes from: its own title and text when they match, else the first reply
     * that does. One query for the whole page, however many results.
     *
     * @param  iterable<Post>  $posts
     * @param  list<string>  $terms
     * @return array<int, string> post id => text
     */
    public function snippetTexts(iterable $posts, array $terms, ?User $viewer = null): array
    {
        $out = [];
        $need = [];
        foreach ($posts as $post) {
            $own = (string) $post->search_text;
            $hay = mb_strtolower(($post->title ?? '').' '.$own);
            $hit = false;
            foreach (self::kept($terms) as $t) {
                if (str_contains($hay, $t)) {
                    $hit = true;
                    break;
                }
            }
            $out[$post->id] = $own !== '' ? $own : (string) $post->title;
            if (! $hit) {
                $need[] = $post->id;
            }
        }
        $known = array_intersect_key($this->matched, array_flip($need)); // an engine named the reply: no need to look for it
        if ($known !== []) {
            foreach (DB::table('replies')->whereIn('id', array_values($known))->get(['post_id', 'search_text']) as $r) {
                $out[(int) $r->post_id] = (string) $r->search_text;
            }
        } elseif ($need !== [] && $terms !== [] && $this->ids === null) {
            [$match, $bind] = $this->match('replies', $terms, true); // twenty threads' replies, not every match there is
            $muted = array_map('intval', $this->mutes->of($viewer)['person']);
            $rows = DB::table('replies')->whereIn('post_id', $need)->whereNull('hidden_at')->whereRaw($match, $bind)
                ->when($muted !== [], fn (QueryBuilder $r) => $r->where(fn (QueryBuilder $w) => $w->whereNull('user_id')->orWhereNotIn('user_id', $muted)))
                ->orderBy('id')->get(['post_id', 'search_text']);
            foreach ($rows->unique('post_id') as $r) {
                $out[(int) $r->post_id] = (string) $r->search_text;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $terms
     * @return array{0: string, 1: list<string>}
     */
    private function match(string $table, array $terms, bool $narrow = false): array
    {
        return self::fullText($table, $table === 'posts' ? ['title', 'search_text'] : ['search_text'], $terms, $narrow);
    }

    /**
     * How well a post matches (its own title and text; matches only in replies sort after).
     *
     * @param  list<string>  $terms
     * @return array{0: string, 1: list<string>}
     */
    private function score(array $terms): array
    {
        return self::fullTextScore('posts', ['title', 'search_text'], $terms);
    }

    /**
     * The full-text condition for a table, every word required, as a prefix. The table needs an index on exactly these
     * columns: a full-text one, or on PostgreSQL one like PG_INDEXES.
     *
     * @param  non-empty-list<string>  $columns
     * @param  list<string>  $terms
     * @param  bool  $narrow  other conditions leave few rows: start from those
     * @return array{0: string, 1: list<string>}
     */
    public static function fullText(string $table, array $columns, array $terms, bool $narrow = false): array
    {
        if (DB::getDriverName() === 'pgsql') {
            return [self::vector($table, $columns)." @@ to_tsquery('english', ?)", [implode(' & ', array_map(fn ($t) => $t.':*', $terms))]];
        }
        if (DB::getDriverName() === 'sqlite') {
            SqliteWords::teach();
            $text = implode(" || ' ' || ", array_map(fn (string $c) => 'coalesce('.DB::getQueryGrammar()->wrap($table.'.'.$c).", '')", $columns));

            return [implode(' and ', array_fill(0, count($terms), $text.' regexp ?')), array_map(SqliteWords::start(...), $terms)];
        }

        // MariaDB and MySQL always start from the full-text index when they can, and then read every match of a common word
        // to find one person's. As a sum they can't, so they pick the best index for the other conditions.
        [$match, $bind] = self::fullTextScore($table, $columns, $terms);

        return [$narrow ? '('.$match.') + 0 > 0' : $match, $bind];
    }

    /**
     * How well a row matches, to order by.
     *
     * @param  non-empty-list<string>  $columns
     * @param  list<string>  $terms
     * @return array{0: string, 1: list<string>}
     */
    public static function fullTextScore(string $table, array $columns, array $terms): array
    {
        if (DB::getDriverName() === 'pgsql') {
            return ['ts_rank('.self::vector($table, $columns).", to_tsquery('english', ?))", [implode(' & ', array_map(fn ($t) => $t.':*', $terms))]];
        }
        if (DB::getDriverName() === 'sqlite') { // how many of the words, and three times as much for the first column, the title
            SqliteWords::teach();
            $each = array_map(fn (string $c, int $i) => array_fill(0, count($terms), ($i === 0 && count($columns) > 1 ? '3 * (' : '(').'coalesce('.DB::getQueryGrammar()->wrap($table.'.'.$c).", '') regexp ?)"), $columns, array_keys($columns));

            return ['('.implode(' + ', array_merge(...$each)).')', array_merge(...array_fill(0, count($columns), array_map(SqliteWords::start(...), $terms)))];
        }

        return ['match('.implode(', ', array_map(fn (string $c) => DB::getQueryGrammar()->wrap($table.'.'.$c), $columns)).') against (? in boolean mode)', [implode(' ', array_map(fn ($t) => '+'.$t.'*', self::kept($terms)))]];
    }

    /**
     * The words that say something. They're also the only ones MySQL and MariaDB have in their index: three letters or
     * more, and none of the very common ones. Asked for "the camera" with every word a must, those would find nothing.
     * Only such words? Then as the start of longer ones.
     *
     * @param  list<string>  $terms
     * @return list<string>
     */
    private static function kept(array $terms): array
    {
        return array_values(array_filter($terms, fn (string $t): bool => mb_strlen($t) > 2 && ! in_array($t, self::NOT_KEPT, true))) ?: $terms;
    }

    /** @param non-empty-list<string> $columns */
    private static function vector(string $table, array $columns): string
    {
        return "to_tsvector('english', ".implode(" || ' ' || ", array_map(fn (string $c) => 'coalesce('.DB::getQueryGrammar()->wrap($table.'.'.$c).", '')", $columns)).')';
    }
}
