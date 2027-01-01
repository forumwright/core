<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Access\PlaceLevels;
use Forumwright\Content\ArticleText;
use Forumwright\Content\CodeColors;
use Forumwright\Embeds\Embeds;
use Forumwright\Knowledge\Articles;
use Forumwright\Knowledge\Checked;
use Forumwright\Knowledge\Feedback;
use Forumwright\Knowledge\Writing;
use Forumwright\Models\KbArticle;
use Forumwright\Models\KbSection;
use Forumwright\Models\User;
use Forumwright\Search\Search;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The knowledge base for readers: its home, a section, an article, and "Was this helpful?". */
final class KnowledgeController
{
    /** Articles listed on a section's card before "All 8 articles". */
    private const ON_CARD = 4;

    public function __construct(private readonly Articles $articles, private readonly Settings $settings) {}

    public function index(Request $request, Search $search): View
    {
        $viewer = $this->viewer($request);
        $open = $this->articles->open($viewer);
        $first = $this->articles->firstOfEach($viewer, self::ON_CARD);
        $writer = $this->articles->canWrite($viewer);
        $sections = $open->whereNull('parent_id')->filter(fn (KbSection $s) => $first->has($s->id))->values();
        $q = $request->query('q');
        $q = is_string($q) ? trim(mb_substr($q, 0, 100)) : '';
        $last = $this->articles->last();
        $found = $q === '' ? null : $this->articles->inOrder($search->articles($q, $viewer, 20, $request->query('exact') === '1'));

        return view('forumwright::knowledge.index', [
            'viewer' => $viewer, 'writer' => $writer, 'sections' => $sections, 'first' => $first, 'total' => $first->sum(fn (Collection $rows) => (int) $rows->first()?->total),
            'closed' => $writer ? $this->closedToMembers($sections) : [], 'q' => $q, 'found' => $found, 'corrected' => $search->corrected, 'all' => $open,
            'words' => array_slice(array_values(array_filter((array) $this->settings->get('kb.words', []), is_string(...))), 0, 5),
            'path' => $this->path($viewer), 'drafts' => $writer ? $this->drafts($viewer) : collect(),
            'recent' => $this->articles->readable($viewer)->when($last !== [], fn (Builder $b) => $b->whereNotIn('section_id', $last))->orderByDesc('changed_at')->orderByDesc('id')->limit(3)->get(['id', 'title', 'section_id', 'changed_at']),
        ]);
    }

    /** What the box at the top offers while someone types. */
    public function suggest(Request $request, Search $search): JsonResponse
    {
        $sections = $this->articles->sections();
        $q = $request->query('q');

        return response()->json($this->articles->inOrder($search->articles(is_string($q) ? mb_substr($q, 0, 100) : '', $this->viewer($request), 5))->map(fn (KbArticle $a) => [
            'title' => $a->title, 'url' => $a->url(), 'section' => (string) $sections->get($a->section_id)?->name, 'color' => (string) $sections->get($a->section_id)?->color,
        ])->all());
    }

    public function section(Request $request, string $section): View
    {
        $viewer = $this->viewer($request);
        $s = $this->articles->sections()->firstWhere('slug', $section);
        abort_unless($s !== null && $this->articles->canOpen($viewer, $s), 404);
        $inside = $this->articles->open($viewer)->where('parent_id', $s->id);
        $list = $this->articles->readable($viewer)->whereIn('section_id', [$s->id, ...$inside->keys()->all()])->orderBy('position')->orderBy('id')->limit(500)->get(['id', 'title', 'summary', 'section_id', 'minutes']);
        $writer = $this->articles->canWrite($viewer);
        abort_if($list->isEmpty() && ! $writer, 404);

        return view('forumwright::knowledge.section', [
            'section' => $s, 'inside' => $inside->filter(fn (KbSection $c) => $list->contains('section_id', $c->id)), 'articles' => $list->groupBy('section_id'), 'count' => $list->count(),
            'parent' => $s->parent_id === null ? null : $this->articles->sections()->get($s->parent_id), 'writer' => $writer, 'public' => $this->articles->canOpen(null, $s),
        ]);
    }

    public function show(Request $request, string $article, Writing $writing, Checked $checked, Feedback $feedback, Theme $theme, Embeds $embeds): View|RedirectResponse
    {
        $viewer = $this->viewer($request);
        $a = KbArticle::query()->with('author:id,handle,display_name,avatar_path')->findOrFail((int) strtok($article, '-'));
        $reads = $this->articles->canRead($viewer, $a);
        $edits = $this->articles->canEdit($viewer, $a);
        abort_unless($reads || $edits, 404);
        $preview = $edits && $a->draft !== null && (! $a->isPublished() || $request->boolean('preview'));
        if (! $preview && $request->url() !== $a->url()) {
            return redirect()->to($a->url(), 301);
        }
        $text = $preview ? $writing->current($a) : ['title' => $a->title, 'summary' => $a->summary, 'body' => (string) $a->body, 'section_id' => $a->section_id, 'minutes' => $a->minutes, 'needs' => $a->needs];
        $section = $this->articles->sections()->get($text['section_id']) ?? $this->articles->sections()->get($a->section_id);
        $beside = $this->articles->readable($viewer)->where('section_id', $section?->id)->orderBy('position')->orderBy('id')->limit(100)->get(['id', 'title', 'section_id']);
        $at = $beside->search(fn (KbArticle $x) => $x->id === $a->id);
        $path = $this->path($viewer);
        $step = $path === null ? false : $path['articles']->search(fn (KbArticle $x) => $x->id === $a->id);

        return view('forumwright::knowledge.article', [
            'article' => $a, 'text' => $text, 'body' => $embeds->page(ArticleText::render($preview ? CodeColors::add($text['body']) : $a->forReaders(), $theme->forcedScheme()), ! $preview), 'outline' => ArticleText::outline($text['body']), 'section' => $section, 'beside' => $beside,
            'parent' => $section?->parent_id === null ? null : $this->articles->sections()->get($section->parent_id),
            'next' => $at === false ? $beside->take(2) : $beside->slice($at + 1)->concat($beside->take($at))->take(2),
            'path' => $path, 'step' => $step, 'viewer' => $viewer, 'edits' => $edits, 'preview' => $preview, 'reads' => $reads, 'public' => $this->articles->canRead(null, $a),
            'checked' => $preview ? null : $checked->on($a), 'asks' => $reads && ! $preview && (bool) $this->settings->get('kb.helpful', true), 'mine' => $reads ? $feedback->mine($viewer, $a, $request->session()) : null,
        ]);
    }

    public function helpful(Request $request, int $article, Feedback $feedback): JsonResponse|RedirectResponse
    {
        $viewer = $this->viewer($request);
        $a = KbArticle::query()->findOrFail($article);
        abort_unless($this->articles->canRead($viewer, $a) && (bool) $this->settings->get('kb.helpful', true), 404);
        $data = $request->validate(['helpful' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:1000']]);
        $feedback->give($viewer, $a, (bool) $data['helpful'], $data['reason'] ?? null, $request->session());

        return $request->expectsJson() ? response()->json(['said' => self::said($a)]) : redirect()->to($a->url().'#helpful');
    }

    /** An editor says an article that needed a look can stay as it is. */
    public function confirm(Request $request, int $article, Writing $writing): RedirectResponse
    {
        $by = $request->user();
        abort_unless($by instanceof User, 403);
        $a = KbArticle::query()->findOrFail($article);
        abort_unless(app(Articles::class)->canRead($by, $a) || app(Articles::class)->canEdit($by, $a), 404); // one they can't read answers like one that isn't there
        $writing->confirm($by, $a);

        return redirect()->to($a->url());
    }

    /** "49 of 52 people found this helpful." */
    public static function said(KbArticle $a): string
    {
        $all = $a->helpful_yes + $a->helpful_no;

        return trans_choice('forumwright::knowledge.found_helpful', $all, ['yes' => number_format($a->helpful_yes), 'count' => number_format($all)]);
    }

    /** @return array{title: string, articles: Collection<int, KbArticle>}|null the owner's starting path, as far as this person may read it */
    private function path(?User $viewer): ?array
    {
        $ids = array_map(intval(...), (array) $this->settings->get('kb.path', []));
        if ($ids === []) {
            return null;
        }
        $articles = $this->articles->readable($viewer)->whereIn('id', $ids)->get(['id', 'title', 'section_id'])->sortBy(fn (KbArticle $a) => array_search($a->id, $ids, true))->values();

        return $articles->count() < 2 ? null : ['title' => trim((string) $this->settings->get('kb.path_title', '')) ?: __('forumwright::knowledge.path_title'), 'articles' => $articles];
    }

    /** @return Collection<int, KbArticle> the writer's own unfinished work */
    private function drafts(?User $viewer): Collection
    {
        return KbArticle::query()->where('draft_by', $viewer?->id)->whereNotNull('draft')->orderByDesc('draft_at')->limit(6)->get(['id', 'title', 'section_id', 'draft_at', 'published_at']);
    }

    /**
     * @param  Collection<int, KbSection>  $sections
     * @return array<int, string> the ones only staff or only admins can open, to say so to them: section id => staff or admins
     */
    private function closedToMembers(Collection $sections): array
    {
        $levels = app(PlaceLevels::class)->read('kb_section', ['forum.view']);

        return array_intersect($sections->mapWithKeys(fn (KbSection $s) => [$s->id => $levels[$s->id.'|forum.view'] ?? PlaceLevels::EVERYONE])->all(), [PlaceLevels::STAFF, PlaceLevels::ADMINS]);
    }

    private function viewer(Request $request): ?User
    {
        return $request->user() instanceof User ? $request->user() : null;
    }
}
