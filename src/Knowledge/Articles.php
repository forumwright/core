<?php

namespace Forumwright\Knowledge;

use Forumwright\Access\AccessResolver;
use Forumwright\Models\KbArticle;
use Forumwright\Models\KbSection;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What may this person read in the knowledge base? The pages, the sitemap, pictures, search and whatever comes later all
 * ask here and nowhere else, so none of them can show more than another. All sections load once per request, so asking
 * about every section on a page costs no extra queries.
 *
 * For extensions too: this stays as it is within a major version.
 */
final class Articles
{
    /** @var Collection<int, KbSection>|null */
    private ?Collection $sections = null;

    public function __construct(private readonly AccessResolver $access) {}

    /** @return Collection<int, KbSection> every section, keyed by id, in display order */
    public function sections(): Collection
    {
        return $this->sections ??= KbSection::query()->orderBy('position')->orderBy('id')->get()->keyBy('id');
    }

    /** A section inside another is never more open than the one it's in. */
    public function canOpen(?User $user, KbSection $section): bool
    {
        $parent = $section->parent_id === null ? null : $this->sections()->get($section->parent_id);

        return $this->access->can($user, 'forum.view', $section) && ($parent === null || $this->access->can($user, 'forum.view', $parent));
    }

    /** @return Collection<int, KbSection> the sections this person may open */
    public function open(?User $user): Collection
    {
        return $this->sections()->filter(fn (KbSection $s) => $this->canOpen($user, $s));
    }

    /**
     * The sections that come last in search. A section inside one of them does too, unless it has a switch of its own.
     *
     * @param  string|null  $asked  leave out those with a word in here
     * @param  list<int>  $tags  and those that count in one of these tags
     * @return list<int>
     */
    public function last(?string $asked = null, array $tags = []): array
    {
        $by = fn (KbSection $s): ?KbSection => $s->comes_last ? $s : (($above = $this->sections()->get($s->parent_id ?? 0))?->comes_last ? $above : null);

        return array_values($this->sections()->filter(fn (KbSection $s): bool => ($one = $by($s)) !== null && ($asked === null || ! $one->liftedBy($asked)) && array_intersect($one->counts_in ?? [], $tags) === [])->map(fn (KbSection $s): int => $s->id)->all());
    }

    /** @return Builder<KbArticle> the published articles this person may read: the one query for all of them */
    public function readable(?User $user): Builder
    {
        return KbArticle::query()->whereNotNull('published_at')->whereNull('withheld_at')->whereIn('section_id', $this->open($user)->keys()->all() ?: [0]);
    }

    public function canRead(?User $user, KbArticle $article): bool
    {
        $section = $this->sections()->get($article->section_id);

        return $article->isPublished() && $article->withheld_at === null && $section !== null && $this->canOpen($user, $section);
    }

    /** Writers work on every article in the sections they can open; managers on all of them. */
    public function canWrite(?User $user): bool
    {
        return $user !== null && $user->hasVerifiedEmail() && ($this->access->can($user, 'kb.write') || $this->access->can($user, 'kb.manage'));
    }

    public function canManage(?User $user): bool
    {
        return $user !== null && $user->hasVerifiedEmail() && $this->access->can($user, 'kb.manage');
    }

    /** The section its draft is going to counts too: those words are for that section's readers. */
    public function canEdit(?User $user, KbArticle $article): bool
    {
        $places = array_unique([$article->section_id, $article->draft['section_id'] ?? $article->section_id]);

        return $this->canWrite($user) && ($this->canManage($user) || $this->open($user)->only($places)->count() === count($places));
    }

    /** @return Collection<int, KbSection> where this person may put an article */
    public function writable(User $user): Collection
    {
        return match (true) {
            $this->canManage($user) => $this->sections(),
            $this->canWrite($user) => $this->open($user),
            default => collect(),
        };
    }

    /**
     * The first few articles of every top section with how many it has, those in the sections inside it included. One
     * query however many sections and articles there are.
     *
     * @return Collection<int, Collection<int, object{id: int, title: string, top: int, total: int}>> top section id => rows
     */
    public function firstOfEach(?User $user, int $each): Collection
    {
        $wrap = fn (string $c): string => DB::connection()->getQueryGrammar()->wrap($c);
        $top = "coalesce({$wrap('kb_sections.parent_id')}, {$wrap('kb_sections.id')})";
        $rows = $this->readable($user)->toBase()->join('kb_sections', 'kb_sections.id', '=', 'kb_articles.section_id')->select(['kb_articles.id', 'kb_articles.title'])
            ->selectRaw("{$top} as top, count(*) over (partition by {$top}) as total, row_number() over (partition by {$top} order by case when {$wrap('kb_sections.parent_id')} is null then 0 else 1 end, {$wrap('kb_sections.position')}, {$wrap('kb_articles.position')}, {$wrap('kb_articles.id')}) as place");

        /** @var Collection<int, Collection<int, object{id: int, title: string, top: int, total: int}>> */
        return DB::query()->fromSub($rows, 'firsts')->where('place', '<=', $each)->orderBy('top')->orderBy('place')->get(['id', 'title', 'top', 'total'])->groupBy('top');
    }

    /**
     * Articles search found, in its order. It only gives what its viewer may read.
     *
     * @param  list<int>  $ids
     * @return Collection<int, KbArticle>
     */
    public function inOrder(array $ids, string ...$also): Collection
    {
        return $ids === [] ? collect() : KbArticle::query()->whereIn('id', $ids)->get(['id', 'title', 'summary', 'section_id', ...$also])
            ->sortBy(fn (KbArticle $a) => array_search($a->id, $ids, true))->values();
    }

    public function flush(): void
    {
        $this->sections = null;
    }
}
