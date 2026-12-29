<?php

namespace Forumwright\Admin\Pages;

use Closure;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\PlaceLevels;
use Forumwright\Admin\Hero;
use Forumwright\Forum\TagAccess;
use Forumwright\Helper\Setup;
use Forumwright\Knowledge\Articles;
use Forumwright\Knowledge\Checked;
use Forumwright\Knowledge\Sections;
use Forumwright\Knowledge\Writing;
use Forumwright\Models\KbArticle;
use Forumwright\Models\KbSection;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Admin → Knowledge base: its sections and who reads them, what readers said, and how it looks to readers. */
final class KnowledgeAdmin extends Page
{
    protected string $view = 'forumwright::admin.knowledge';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Knowledge base';

    protected static ?string $title = 'Knowledge base';

    protected static ?string $slug = 'knowledge-base';

    protected static ?int $navigationSort = 91;

    #[Url(except: 'sections')]
    public string $tab = 'sections';

    /** The section being edited; 0 for a new one. */
    public ?int $editing = null;

    /** @var array{name: string, description: string, icon: string, color: string, parent_id: int|string|null, level: string, comes_last: bool, lift_words: string, counts_in: list<int|string>} */
    public array $form = ['name' => '', 'description' => '', 'icon' => 'book', 'color' => '#2b59c3', 'parent_id' => '', 'level' => 'everyone', 'comes_last' => false, 'lift_words' => '', 'counts_in' => []];

    /** @var array{name: string, helpful: bool, words: string, path_title: string, check: string, check_version: string} */
    public array $site = ['name' => '', 'helpful' => true, 'words' => '', 'path_title' => '', 'check' => 'off', 'check_version' => ''];

    /** @var list<int> the starting path, in order */
    public array $path = [];

    public string $addToPath = '';

    public static function canAccess(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(Articles::class)->canManage($me);
    }

    public function mount(Settings $settings): void
    {
        $this->site = [
            'name' => (string) $settings->get('kb.name', ''), 'helpful' => (bool) $settings->get('kb.helpful', true), 'words' => implode(', ', (array) $settings->get('kb.words', [])),
            'path_title' => (string) $settings->get('kb.path_title', ''), 'check' => (string) $settings->get('kb.check', Checked::OFF), 'check_version' => (string) $settings->get('kb.check_version', ''),
        ];
        $this->path = array_values(array_map(intval(...), (array) $settings->get('kb.path', [])));
    }

    public function open(string $tab): void
    {
        $this->tab = in_array($tab, ['sections', 'feedback', 'settings'], true) ? $tab : 'sections';
    }

    public function edit(int $id): void
    {
        $this->resetErrorBag();
        if ($this->editing === $id) {
            $this->editing = null;

            return;
        }
        $s = $id === 0 ? null : $this->section($id);
        $this->editing = $id;
        $this->form = [
            'name' => (string) $s?->name, 'description' => (string) $s?->description, 'icon' => $s === null ? 'book' : $s->icon, 'color' => $s === null ? Sections::COLORS[0] : $s->color,
            'parent_id' => $s === null ? '' : (string) $s->parent_id, 'level' => $s === null ? 'everyone' : app(Sections::class)->own()[$s->id],
            'comes_last' => (bool) $s?->comes_last, 'lift_words' => implode(', ', $s->lift_words ?? []), 'counts_in' => array_values(array_map(strval(...), array_intersect($s->counts_in ?? [], app(TagAccess::class)->visible($this->me())->keys()->all()))),
        ];
    }

    public function saveSection(Sections $sections): void
    {
        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:80'], 'form.description' => ['nullable', 'string', 'max:200'], 'form.icon' => ['required', 'string'], 'form.color' => ['required', 'string'],
            'form.parent_id' => ['nullable', 'integer'], 'form.level' => ['required', Rule::in(PlaceLevels::LEVELS)], 'form.comes_last' => ['boolean'], 'form.lift_words' => ['nullable', 'string', 'max:5000'], 'form.counts_in' => ['array'], 'form.counts_in.*' => ['integer'],
        ], [], ['form.name' => 'name', 'form.description' => 'description', 'form.lift_words' => 'words'])['form'];
        $data['lift_words'] = preg_split('/[,，、،\n]/u', (string) $data['lift_words']) ?: [];
        // A tag this person can't see isn't shown to them, and stays picked.
        $mine = app(TagAccess::class)->visible($this->me())->keys()->all();
        $kept = $this->editing === 0 ? [] : array_diff($this->section((int) $this->editing)->counts_in ?? [], $mine);
        $data['counts_in'] = [...array_intersect(array_map(intval(...), $data['counts_in'] ?? []), $mine), ...$kept];
        $this->guarded(fn () => $sections->save($this->me(), $this->editing === 0 ? null : $this->section((int) $this->editing), ['parent_id' => ($data['parent_id'] ?? '') === '' ? null : (int) $data['parent_id']] + $data));
        $this->editing = null;
        $this->said();
    }

    public function deleteSection(Sections $sections): void
    {
        $this->guarded(fn () => $sections->delete($this->me(), $this->section((int) $this->editing)));
        $this->editing = null;
        $this->said('Section deleted.');
    }

    public function sortSection(int|string $item, int $position): void
    {
        // The list shows top sections with the ones inside them under each: what's at that spot now is where it goes.
        $shown = $this->inOrder();
        $at = $shown[$position] ?? null;
        app(Sections::class)->place($this->me(), (int) $item, $at === null ? count($shown) : (int) array_search($at, app(Articles::class)->sections()->keys()->all(), true));
    }

    public function moveArticle(int $id, int $by): void
    {
        $a = KbArticle::query()->findOrFail($id);
        $ids = KbArticle::query()->where('section_id', $a->section_id)->orderBy('position')->orderBy('id')->pluck('id')->all();
        app(Sections::class)->placeArticle($this->me(), $a, max(0, (int) array_search($id, $ids, true) + ($by < 0 ? -1 : 1)));
    }

    public function saveSite(Settings $settings): void
    {
        $this->allowed();
        $data = $this->validate([
            'site.name' => ['nullable', 'string', 'max:40'], 'site.helpful' => ['boolean'], 'site.words' => ['nullable', 'string', 'max:300'], 'site.path_title' => ['nullable', 'string', 'max:80'],
            'site.check' => ['required', 'in:off,site,own'], 'site.check_version' => ['nullable', 'required_if:site.check,own', 'string', 'max:40'],
        ], ['site.check_version.required_if' => 'Type the version you check on now.'], ['site.name' => 'name'])['site'];
        $words = array_values(array_unique(array_filter(array_map(fn (string $w) => mb_substr(trim($w), 0, 40), preg_split('/[,\n]/', (string) $data['words']) ?: []))));
        foreach ([
            'kb.name' => trim((string) $data['name']), 'kb.helpful' => (bool) $data['helpful'], 'kb.words' => array_slice($words, 0, 5), 'kb.path_title' => trim((string) $data['path_title']),
            'kb.check' => $data['check'], 'kb.check_version' => trim((string) $data['check_version']), 'kb.path' => $this->path,
        ] as $key => $value) {
            $settings->set($key, $value);
        }
        $this->site['words'] = implode(', ', array_slice($words, 0, 5));
        $this->said();
    }

    public function updatedAddToPath(): void
    {
        $id = (int) $this->addToPath;
        if ($id > 0 && ! in_array($id, $this->path, true) && count($this->path) < 7 && KbArticle::query()->whereKey($id)->whereNotNull('published_at')->exists()) {
            $this->path[] = $id;
        }
        $this->addToPath = '';
    }

    public function movePath(int $at, int $by): void
    {
        $to = $at + ($by < 0 ? -1 : 1);
        if (isset($this->path[$at], $this->path[$to])) {
            [$this->path[$at], $this->path[$to]] = [$this->path[$to], $this->path[$at]];
        }
    }

    public function dropFromPath(int $at): void
    {
        unset($this->path[$at]);
        $this->path = array_values($this->path);
    }

    public function deleteReason(int $id): void
    {
        $this->allowed();
        DB::table('kb_feedback')->where('id', $id)->update(['reason' => null]);
    }

    protected function getViewData(): array
    {
        $articles = app(Articles::class);
        $sections = $articles->sections();
        $counts = DB::table('kb_articles')->groupBy('section_id')->selectRaw('section_id, sum(case when published_at is null then 0 else 1 end) as live, sum(case when published_at is null then 1 else 0 end) as drafts')->get()->keyBy('section_id');
        $votes = $this->tab === 'feedback';
        $attention = app(Writing::class)->needsAttention($this->me());

        return [
            'hero' => $this->hero($sections->count(), (int) $counts->sum('live'), (int) $counts->sum('drafts'), $attention->count()),
            'sections' => $sections, 'order' => $this->inOrder(), 'counts' => $counts, 'readers' => app(Sections::class)->readers(), 'last' => $articles->last(), 'tags' => $this->editing !== null && $this->form['comes_last'] ? $this->tags() : [], 'helps' => app(Setup::class)->on(), 'attention' => $attention,
            'inSection' => $this->editing ? KbArticle::query()->where('section_id', $this->editing)->orderBy('position')->orderBy('id')->limit(200)->get(['id', 'title', 'published_at']) : collect(),
            'published' => KbArticle::query()->whereNotNull('published_at')->orderBy('title')->limit(500)->pluck('title', 'id'), 'siteVersion' => Checked::site(),
            'voted' => $votes ? KbArticle::query()->where(fn ($q) => $q->where('helpful_no', '>', 0)->orWhere('helpful_yes', '>', 0))->orderByDesc('helpful_no')->orderByDesc('helpful_yes')->limit(50)->get(['id', 'title', 'section_id', 'helpful_yes', 'helpful_no']) : collect(),
            'reasons' => $votes ? DB::table('kb_feedback')->join('kb_articles', 'kb_articles.id', '=', 'kb_feedback.article_id')->whereNotNull('kb_feedback.reason')->orderByDesc('kb_feedback.id')->limit(50)->get(['kb_feedback.id', 'kb_feedback.reason', 'kb_feedback.created_at', 'kb_articles.id as article_id', 'kb_articles.title']) : collect(),
        ];
    }

    private function hero(int $sections, int $live, int $drafts, int $attention): Hero
    {
        $rings = [
            ['v' => Hero::short($sections), 't' => $sections === 1 ? 'section' : 'sections'] + ($sections === 0 ? ['c' => 'off'] : []),
            ['v' => Hero::short($live), 't' => $live === 1 ? 'article' : 'articles', 'c' => $live > 0 ? 'ok' : 'off'],
            ['v' => Hero::short($drafts), 't' => $drafts === 1 ? 'draft' : 'drafts'] + ($drafts === 0 ? ['c' => 'off'] : []),
        ];

        return match (true) {
            $attention > 0 => new Hero('needs', 'book-open', $attention === 1 ? 'An article needs a look' : ($attention >= 50 ? '50 or more' : $attention).' articles need a look', 'What they say may no longer hold up. They’re listed below.', ['wait', 'Needs you'], $rings),
            $live > 0 => new Hero('content', 'book-open', 'Answers people find themselves', 'Search finds them too, and each person only sees what they may read.', ['ok', 'Published'], $rings),
            default => new Hero('content', 'book-open', 'Nothing is published yet', 'It shows up in your site’s menu once you publish an article.', ['off', 'Not visible yet'], $rings),
        };
    }

    /** @return list<array{id: int, name: string, helper: bool}> the tags this person can see, and whether the AI helper answers there */
    private function tags(): array
    {
        $tags = app(TagAccess::class);

        return array_values($tags->visible($this->me())->map(fn (Tag $t): array => ['id' => $t->id, 'name' => implode(' › ', array_map(fn (Tag $one): string => $one->name, [...$tags->above($this->me(), $t), $t])),
            'helper' => app(Setup::class)->answersIn($t->id) && $tags->canView(null, $t)])->all());
    }

    /** @return list<int> section ids as the list shows them: each top section, then the ones inside it */
    private function inOrder(): array
    {
        $all = app(Articles::class)->sections();

        return array_values($all->whereNull('parent_id')->flatMap(fn (KbSection $s) => [$s->id, ...$all->where('parent_id', $s->id)->pluck('id')->all()])->all());
    }

    private function section(int $id): KbSection
    {
        return KbSection::query()->findOrFail($id);
    }

    /** The service speaks of "name"; the field here is "form.name". */
    private function guarded(Closure $do): void
    {
        try {
            $do();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $m, string $k) => ['form.'.$k => $m])->all());
        }
    }

    private function said(string $what = 'Saved.'): void
    {
        Notification::make()->title($what)->success()->send();
    }

    private function allowed(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
