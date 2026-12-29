<?php

namespace Forumwright\Knowledge;

use Forumwright\Models\KbArticle;
use Forumwright\Models\User;
use Forumwright\Search\AnyWord;
use Forumwright\Search\ArticleSource;
use Forumwright\Search\Search;
use Forumwright\Search\SqliteWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** The knowledge base for search: what is found, and by whom, is always what Articles says they may read. */
final class ArticleSearch implements ArticleSource
{
    /** How many matches are compared: PostgreSQL reads all of a text to rank it. Titles go first, then what changed last. */
    private const RANKED = 200;

    public function __construct(private readonly Articles $articles) {}

    public function places(?User $viewer): array
    {
        return array_values($this->articles->open($viewer)->keys()->map(self::place(...))->all());
    }

    public function last(string $q): array
    {
        return array_map(self::place(...), $this->articles->last($q));
    }

    public function readable(array $ids, ?User $viewer): array
    {
        return $ids === [] ? [] : self::ids($this->articles->readable($viewer)->whereIn('id', $ids));
    }

    public function search(array $terms, ?User $viewer, int $limit, array $last = []): array
    {
        $last = self::sections($last);
        $terms = array_values(array_diff($terms, AnyWord::SMALL)) ?: $terms;
        $long = array_values(array_filter($terms, fn (string $t): bool => mb_strlen($t) > 2)); // MariaDB's index starts at three letters
        $found = [];
        if ($long !== []) {
            [$match, $bind] = Search::fullText('kb_articles', ['title', 'words'], $long);
            [$score, $scoreBind] = Search::fullTextScore('kb_articles', ['title', 'words'], $long);
            $query = $this->articles->readable($viewer)->whereRaw($match, $bind);
            foreach (array_diff($terms, $long) as $short) {
                $query->where(fn (Builder $q) => $this->has($q, 'words', $short));
            }
            $found = self::ids($this->titleFirst($this->lastOnes($query, $last), $long)->orderByDesc('changed_at')->orderBy('id')->limit(self::RANKED));
            $found = count($found) < 2 ? $found : self::ids($this->titleFirst($this->lastOnes(KbArticle::query()->whereIn('id', $found), $last), $long)->orderByRaw($score.' desc', $scoreBind)->orderBy('id')->limit($limit));
        }
        if ($found !== []) {
            return $found;
        }
        // Part of a word ("mail" in "webmail"), and languages without spaces: title and summary, letter by letter.
        $query = $this->articles->readable($viewer);
        foreach ($terms as $term) {
            $query->where(fn (Builder $q) => $this->has($this->has($q, 'title', $term), 'summary', $term));
        }

        return self::ids($this->titleFirst($this->lastOnes($query, $last), $terms)->orderBy('title')->orderBy('id')->limit($limit));
    }

    public function searchAny(array $terms, ?User $viewer, int $limit, array $without = []): array
    {
        $without = self::sections($without);
        $rows = function (?string $term) use ($viewer, $without): QueryBuilder {
            $query = $this->articles->readable($viewer)->when($without !== [], fn (Builder $q) => $q->whereNotIn('section_id', $without))->toBase()->select('id');
            if ($term !== null && mb_strlen($term) < 3) { // MariaDB's index starts at three letters
                $pgsql = DB::getDriverName() === 'pgsql';
                SqliteWords::teach();

                return $query->whereRaw(DB::getQueryGrammar()->wrap('words').($pgsql ? ' ~* ?' : ' regexp ?'), [$pgsql ? '\\y'.$term.'\\y' : '\\b'.$term.'\\b']);
            }
            [$match, $bind] = $term === null ? ['1 = 1', []] : Search::fullText('kb_articles', ['title', 'words'], [$term]);

            return $query->whereRaw($match, $bind);
        };

        return array_slice(array_keys(AnyWord::rank($terms, $rows, fn (array $ids): array => KbArticle::query()->whereIn('id', $ids)->pluck('title', 'id')->all())), 0, $limit);
    }

    public function documents(array $ids): array
    {
        return array_values(KbArticle::query()->whereIn('id', $ids)->whereNotNull('published_at')->whereNull('withheld_at')->get(['id', 'section_id', 'user_id', 'changed_at', 'title', 'words'])
            ->map(fn (KbArticle $a): array => ['id' => $a->id, 'place' => 'k'.$a->section_id, 'author' => (int) $a->user_id, 'at' => (int) $a->changed_at?->getTimestamp(), 'title' => $a->title, 'body' => (string) $a->words])->all());
    }

    public function after(int $id, int $limit): array
    {
        return self::ids($this->live()->where('id', '>', $id)->orderBy('id')->limit($limit));
    }

    public function count(): int
    {
        return $this->live()->count();
    }

    /** @return Builder<KbArticle> */
    private function live(): Builder
    {
        return KbArticle::query()->whereNotNull('published_at')->whereNull('withheld_at');
    }

    private static function place(int $section): string
    {
        return 'k'.$section;
    }

    /**
     * @param  list<string>  $places
     * @return list<int>
     */
    private static function sections(array $places): array
    {
        return array_map(fn (string $place): int => (int) substr($place, 1), $places);
    }

    /**
     * @param  Builder<KbArticle>  $query
     * @param  list<int>  $last
     * @return Builder<KbArticle> what's in these sections after everything else
     */
    private function lastOnes(Builder $query, array $last): Builder
    {
        return $last === [] ? $query : $query->orderByRaw('case when '.DB::getQueryGrammar()->wrap('section_id').' in ('.implode(', ', $last).') then 1 else 0 end');
    }

    /**
     * @param  Builder<KbArticle>  $query
     * @param  list<string>  $terms
     * @return Builder<KbArticle> the more of the words are in the title, the higher
     */
    private function titleFirst(Builder $query, array $terms): Builder
    {
        $one = 'case when '.DB::getQueryGrammar()->wrap('title').' '.self::like().' ? then 1 else 0 end';

        return $query->orderByRaw(implode(' + ', array_fill(0, count($terms), $one)).' desc', array_map(self::part(...), $terms));
    }

    /**
     * @param  Builder<KbArticle>  $query
     * @return Builder<KbArticle>
     */
    private function has(Builder $query, string $column, string $term): Builder
    {
        return $query->orWhere($column, self::like(), self::part($term));
    }

    private static function like(): string
    {
        return DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    /** Search::terms() gives letters and digits only, so there's nothing to escape. */
    private static function part(string $term): string
    {
        return '%'.$term.'%';
    }

    /**
     * @param  Builder<KbArticle>  $query
     * @return list<int>
     */
    private static function ids(Builder $query): array
    {
        return array_values($query->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
