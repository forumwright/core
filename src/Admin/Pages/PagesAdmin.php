<?php

namespace Forumwright\Admin\Pages;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Admin\Hero;
use Forumwright\Models\Page as BuiltPage;
use Forumwright\Models\User;
use Forumwright\Pages\BlockRegistry;
use Forumwright\Pages\Pages;
use Forumwright\Pages\Pictures;
use Forumwright\Pages\Renderer;
use Forumwright\Pages\Starters;
use Forumwright\Settings\Settings;
use Forumwright\Support\Pro;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/** Admin → Pages: every built page, and the finished ones to start a new one from (Pro). */
final class PagesAdmin extends Page
{
    protected string $view = 'forumwright::admin.pages';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?string $navigationLabel = 'Pages';

    protected static ?string $title = 'Pages';

    protected static ?string $slug = 'pages';

    protected static ?int $navigationSort = 4;

    /** Picking what a new page starts from. */
    #[Locked]
    public bool $picking = false;

    public string $from = 'event';

    public static function canAccess(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'pages.manage');
    }

    /** The finished home page is waiting here, as a draft, on a site that has none. */
    public function mount(Starters $starters): void
    {
        $starters->home($this->me());
    }

    public function pick(bool $on): void
    {
        $this->picking = $on && app(Pro::class)->has(Pages::PRO);
    }

    public function begin(Starters $starters, bool $empty = false): void
    {
        $me = $this->me();
        if (! app(Pro::class)->has(Pages::PRO)) {
            return;
        }
        $this->redirect(route('forumwright.pages.edit', $starters->page($me, $empty ? null : $this->from)));
    }

    public function showInMenu(Pages $pages, int $id, bool $on): void
    {
        $me = $this->me();
        $page = BuiltPage::query()->where('kind', '<>', BuiltPage::HOME)->findOrFail($id);
        $pages->inMenu($page, $me, $on);
        Notification::make()->title(match (true) {
            ! $on => 'Taken out of the menu.', $page->isLive() => 'Added to the end of the menu.', default => 'It joins the menu when it’s published.',
        })->success()->send();
    }

    public function takeDown(Pages $pages, int $id): void
    {
        $me = $this->me();
        $pages->unpublish(BuiltPage::query()->whereNotNull('published_at')->findOrFail($id), $me);
        Notification::make()->title('Taken down. It’s a draft again.')->success()->send();
    }

    public function remove(Pages $pages, int $id): void
    {
        $me = $this->me();
        $pages->delete(BuiltPage::query()->where('kind', '<>', BuiltPage::HOME)->findOrFail($id), $me);
        Notification::make()->title('Deleted.')->success()->send();
    }

    protected function getViewData(): array
    {
        $pro = app(Pro::class)->has(Pages::PRO);
        if ($this->picking) {
            return ['hero' => new Hero('content', 'rectangle-group', 'What are you making?', 'Pick a finished page, then change the words and pictures.'), 'pro' => $pro, 'finished' => app(BlockRegistry::class)->finishedPages(), 'rows' => []];
        }
        $rows = BuiltPage::query()->orderByRaw('case when kind = ? then 0 else 1 end', [BuiltPage::HOME])->orderByDesc('id')->limit(200)
            ->get(['id', 'kind', 'slug', 'title', 'blocks', 'look', 'menu_name', 'published_at', 'publish_at', 'waiting', 'audience']);
        $trouble = (array) app(Settings::class)->get(Renderer::TROUBLE, []);
        $registry = app(BlockRegistry::class);
        $broken = fn (int $id): string => implode(', ', array_unique(array_map(fn (string $type): string => $registry->get($type)?->name() ?? 'The whole page', $trouble[$id] ?? [])));
        $pages = app(Pages::class);
        $me = auth()->user() instanceof User ? auth()->user() : null;
        $has = $rows->mapWithKeys(fn (BuiltPage $p): array => [$p->id => $p->isHome() ? null : $pages->addressOf((string) $p->chosen('slug'))])->all();
        $pictures = app(Pictures::class);
        $firsts = $rows->mapWithKeys(fn (BuiltPage $p): array => [$p->id => Pictures::firstIn($p->blocks)])->all();
        $pictures->prime($firsts);

        return ['hero' => $this->hero($rows, $pro, count(array_intersect_key($trouble, $firsts)), count(array_filter($has))), 'pro' => $pro, 'finished' => [], 'rows' => $rows->map(fn (BuiltPage $p): array => ['page' => $p, 'picture' => ($found = $pictures->find($firsts[$p->id])) === null ? null : array_values($found['urls'])[0], 'broken' => $broken($p->id), 'has' => $has[$p->id], 'menu' => $pages->whereInMenu($p, $me), 'address' => $p->isHome() ? '/' : '/'.($p->isLive() ? $p->slug : $p->chosen('slug')), 'title' => $p->isLive() ? $p->title : (string) $p->chosen('title')])->all()];
    }

    /** @param Collection<int, BuiltPage> $rows the newest 200, the home page first */
    private function hero(Collection $rows, bool $pro, int $broken, int $lost): Hero
    {
        $live = $rows->filter(fn (BuiltPage $p): bool => $p->isLive())->count();
        $set = $rows->filter(fn (BuiltPage $p): bool => ! $p->isLive() && $p->publish_at !== null)->count();
        $drafts = $rows->count() - $live - $set;
        $all = $rows->count() < 200; // the list stops there, so a number from it would be wrong
        $rings = $all ? [
            ['v' => Hero::short($live), 't' => 'live', 'c' => $live > 0 ? 'ok' : 'off'],
            ...($set > 0 ? [['v' => Hero::short($set), 't' => 'set for a date']] : []),
            ['v' => Hero::short($drafts), 't' => $drafts === 1 ? 'draft' : 'drafts'] + ($drafts === 0 ? ['c' => 'off'] : []),
        ] : [];
        if ($broken > 0) {
            return new Hero('needs', 'rectangle-group', $broken === 1 ? 'A page needs a look' : $broken.' pages need a look', 'A part can’t be drawn right now. Visitors see how it looked before, or the page without it. The list says which.', ['wait', 'Needs you'], $rings);
        }

        if ($lost > 0) {
            return new Hero('needs', 'rectangle-group', $lost === 1 ? 'A page lost its address' : $lost.' pages lost their address', 'Something else on your site answers there now, so nobody sees the page. The list says what.', ['wait', 'Needs you'], $rings);
        }

        return new Hero('content', 'rectangle-group', $live === 0 && $all ? 'No page is live yet' : 'Pages of your own',
            $pro ? 'For everyone, for members or for one group. They can be in the menu.' : 'The free version has the home page. Pro adds as many as you like.', null, $rings);
    }

    private function me(): User
    {
        $me = auth()->user();
        if (! $me instanceof User || ! self::canAccess()) {
            throw new AuthorizationException;
        }

        return $me;
    }
}
