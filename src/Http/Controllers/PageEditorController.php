<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Course;
use Forumwright\Models\Group;
use Forumwright\Models\Page;
use Forumwright\Models\PageVersion;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Block;
use Forumwright\Pages\BlockRegistry;
use Forumwright\Pages\Design;
use Forumwright\Pages\Field;
use Forumwright\Pages\Icons;
use Forumwright\Pages\Look;
use Forumwright\Pages\Pages;
use Forumwright\Pages\Pictures;
use Forumwright\Pages\Renderer;
use Forumwright\Pages\Starters;
use Forumwright\Pages\Tune;
use Forumwright\Settings\Settings;
use Forumwright\Settings\ShareImage;
use Forumwright\Support\Pro;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The page editor. The page in the middle is drawn by the same code visitors get, in a frame of its own (canvas), and
 * each change asks for just that block again (draw). The draft saves by itself; nothing shows until it's published.
 */
final class PageEditorController extends Controller
{
    public function __construct(private readonly Pages $pages, private readonly Renderer $renderer, private readonly BlockRegistry $registry, private readonly Pro $pro) {}

    public function edit(Request $request, Page $page): View
    {
        $me = $this->me($request);
        $key = Str::random(20);
        $mine = $this->pages->edit($page, $me, $key, $page->editing_by === $me->id); // a reload, or a second tab: the last one opened has it
        $page->refresh()->load('editor:id,display_name');
        $kinds = [];
        foreach ($this->registry->all() as $type => $block) {
            $layouts = $block->layouts();
            $starter = Field::cleanAll($block->fields(), $block->starter());
            $kinds[$type] = [
                'name' => $block->name(), 'icon' => $this->icon($block), 'shelf' => $shelf = $this->registry->shelf($block), 'layouts' => array_map(fn ($k, $n): array => [(string) $k, $n], array_keys($layouts), $layouts),
                'tone' => $block->hasTone(), 'live' => ($block->keeps($starter) !== null || $block->perVisitor($starter)) && $shelf === Block::LIVE, 'fields' => array_map(fn (Field $f): array => $f->toArray(), $block->fields()),
                'starter' => (object) $starter, 'design' => (object) ($block->dressed() ?? []), 'locked' => ! $this->pages->mayChange($block, $me), 'pro' => $block->feature() !== null, 'opens' => $block->opens(),
            ];
        }

        return view('forumwright::pages.editor', ['page' => $page, 'boot' => [
            'id' => $page->id, 'title' => $page->title, 'home' => $page->isHome(), 'key' => $key, 'rev' => $page->rev, 'mine' => $mine, 'editor' => $mine ? null : $page->editor?->display_name,
            'blocks' => $page->blocks, 'look' => (object) ($page->look ?? []), 'live' => $page->isLive(), 'same' => $page->isLive() && $page->live === ['blocks' => $page->blocks, 'look' => $page->look],
            'kinds' => $kinds, 'design' => array_map(fn (Field $f): array => $f->toArray(), Design::fields()), 'tune' => array_map(fn (string $group, array $fields): array => [$group, __('forumwright::pages.tune_'.$group), array_map(fn (Field $f): array => $f->toArray(), $fields)], array_keys(Tune::groups()), Tune::groups()), 'corrected' => (object) $this->corrected($page->blocks, $page->look), 'lookFields' => array_map(fn (Field $f): array => $f->toArray(), Look::fields()),
            'pro' => $this->pro->has(Pages::PRO), 'art' => Pictures::OFFERED, 'artSizes' => array_map(fn (array $size): int => min(640, $size[0]), Pictures::ART), 'pictures' => $this->pictureUrls($page->blocks, $page->look), 'max' => Pages::MAX_BLOCKS,
            'icons' => Icons::PATHS, 'iconPick' => Icons::FOR_CARDS, 'words' => __('forumwright::pages.ed'), 'pages' => Page::query()->whereNotNull('published_at')->where('kind', '<>', Page::HOME)->orderBy('title')->limit(200)->get(['id', 'title'])->map(fn (Page $p): array => [$p->id, $p->title]),
            'admin' => $me->can('admin.access') ? ['pages' => url('/admin/pages'), 'appearance' => url('/admin/appearance'), 'pro' => url('/admin/pro')] : null, 'site' => (string) parse_url(url('/'), PHP_URL_HOST), 'home_url' => url('/'), 'share' => app(ShareImage::class)->url(),
            'publish' => $this->publishing($page), 'url' => $page->url(), 'preview' => $this->pages->previewLink($page),
        ]]);
    }

    /** The page in the editor's frame: every block, hidden ones too, marked so it can be clicked and typed into. */
    public function canvas(Request $request, Page $page): View
    {
        $version = $request->integer('version') ? PageVersion::query()->where('page_id', $page->id)->findOrFail($request->integer('version')) : null;
        $blocks = $version->live['blocks'] ?? $page->blocks;
        $look = $version === null ? $page->look : ($version->live['look'] ?? null);

        if ($request->query('as') !== 'me') {
            Pages::asVisitor(); // the header around it too
        }

        return view('forumwright::pages.canvas', ['title' => $page->title, 'noindex' => true, 'look' => $look, 'tuned' => Design::css($blocks, $look), 'editing' => $version === null,
            'html' => $version === null ? implode('', $this->drawn($request, $blocks)) : $this->renderer->preview(['blocks' => $blocks, 'look' => $look], $this->audience($request))]);
    }

    /** One of every block, for the picker: real ones, with what a new one starts with. */
    public function shelf(Request $request, Page $page): JsonResponse
    {
        $blocks = app(Starters::class)->blocks(array_map(fn (string $type): array => [$type], array_keys($this->registry->all())));
        app(Pictures::class)->prime($blocks);
        $html = [];
        foreach ($blocks as $b) {
            $html[$b['type']] = $this->renderer->block($b + ['layout' => '', 'tone' => 'page'], new Audience, ['main' => false, 'first' => false, 'under' => 'var(--fw-bg)'], true);
        }

        return response()->json($html);
    }

    /** Some of the draft's blocks, drawn as they'd look now; nothing is saved. */
    public function draw(Request $request, Page $page): JsonResponse
    {
        $blocks = $this->pages->clean($this->given($request)['blocks'], $page->blocks, $this->me($request));
        $look = Look::clean($request->input('look'));

        return response()->json(['html' => (object) $this->drawn($request, $blocks, array_filter((array) $request->input('draw'), 'is_string')), 'css' => Look::css($look).Design::css($blocks, $look), 'scheme' => Look::scheme($look), 'corrected' => (object) $this->corrected($blocks, $look)]);
    }

    /**
     * Colors nobody could have read, and what they're drawn as: by block id, or '' for the whole page.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>|null  $look
     * @return array<string, list<array{field: string, dark: bool, chosen: string, drawn: string}>>
     */
    private function corrected(array $blocks, ?array $look): array
    {
        $out = ['' => Tune::corrected($look['tune'] ?? null, Look::grounds($look))];
        foreach ($blocks as $b) {
            $out[$b['id']] = Tune::corrected($b['design']['tune'] ?? null, Design::grounds($b, $look));
        }

        return array_filter($out);
    }

    public function save(Request $request, Page $page): JsonResponse
    {
        $rev = $this->pages->save($page, $this->me($request), (string) $request->input('key'), $request->integer('rev'), $this->given($request));

        return $rev === null ? $this->taken($page) : response()->json(['rev' => $rev]);
    }

    /** "I'm still here", and "let me take over". */
    public function editing(Request $request, Page $page): JsonResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'size:20'], 'take' => ['boolean']]);

        return $this->pages->edit($page, $this->me($request), $data['key'], (bool) ($data['take'] ?? false)) ? response()->json($page->refresh()->only(['rev', 'blocks', 'look'])) : $this->taken($page);
    }

    public function publish(Request $request, Page $page): JsonResponse
    {
        if ((int) $request->input('rev') !== $page->rev) {
            return $this->taken($page);
        }
        $page = $this->pages->publish($page, $this->me($request), (array) $request->input('with'));

        return response()->json(['live' => $page->isLive(), 'same' => $page->publish_at === null, 'url' => $page->url(), 'publish' => $this->publishing($page)]);
    }

    /** Turns off the links given out, and hands the editor a new one. */
    public function endPreviews(Request $request, Page $page): JsonResponse
    {
        $this->pages->endPreviews($page, $this->me($request));

        return response()->json(['preview' => $this->pages->previewLink($page)]);
    }

    public function unschedule(Request $request, Page $page): JsonResponse
    {
        $this->pages->unschedule($page, $this->me($request));

        return response()->json(['publish' => $this->publishing($page)]);
    }

    public function unpublish(Request $request, Page $page): JsonResponse
    {
        $this->pages->unpublish($page, $this->me($request));

        return response()->json(['live' => false, 'publish' => $this->publishing($page)]);
    }

    public function picture(Request $request, Page $page, Pictures $pictures): JsonResponse
    {
        $request->validate(['picture' => ['required', 'image', 'max:12288']], ['picture.*' => __('forumwright::pages.ed.picture_bad')]);
        $p = $pictures->upload($page, $request->file('picture'));

        return response()->json(['id' => $p->id, 'url' => Pictures::local((string) array_values($p->urls())[0])]);
    }

    public function versions(Page $page): JsonResponse
    {
        return response()->json($page->versions()->with('user:id,display_name')->limit(Pages::VERSIONS_PRO + 5)->get(['id', 'user_id', 'draft', 'created_at'])
            ->map(fn (PageVersion $v): array => ['id' => $v->id, 'when' => $v->created_at?->toIso8601String(), 'who' => $v->user?->display_name, 'draft' => $v->draft]));
    }

    public function restore(Request $request, Page $page, PageVersion $version): JsonResponse
    {
        abort_unless($version->page_id === $page->id, 404);
        if ($this->pages->restore($page, $version, $this->me($request), (string) $request->input('key'), $request->integer('rev')) === null) {
            return $this->taken($page);
        }

        return response()->json(['blocks' => $page->blocks, 'look' => (object) ($page->look ?? []), 'rev' => $page->rev, 'pictures' => (object) $this->pictureUrls($page->blocks, $page->look)]);
    }

    /** Tags, groups, courses or members to pick from, by a few letters or by number. */
    public function choices(Request $request, string $of): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))));
        [$query, $name] = match ($of) {
            'tag' => [Tag::query()->whereIn('id', app(TagAccess::class)->visible($this->me($request))->keys()->all()), 'name'], // a tag that's closed to whoever builds the page has no name here either
            'group' => [app(GroupAccess::class)->readable($this->me($request), Group::query()->whereNull('course_id')), 'name'], // as the directory: private ones too, and none that isn't there for whoever builds the page
            'course' => [Course::query()->whereNotNull('published_at'), 'title'],
            default => [User::query()->active()->people()->fromHere()->arrived(), 'display_name'],
        };

        return response()->json($query->when($ids !== [], fn ($w) => $w->whereIn('id', $ids), fn ($w) => $q === '' ? $w : $w->whereLike($name, addcslashes($q, '%_\\').'%'))->orderBy($name)->limit(30)->get(['id', $name])
            ->map(fn ($m): array => ['id' => $m->getKey(), 'name' => (string) $m->getAttribute($name)]));
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<string>|null  $only
     * @return array<string, string> by block id
     */
    private function drawn(Request $request, array $blocks, ?array $only = null): array
    {
        $who = $this->audience($request);
        app(Pictures::class)->prime($blocks);
        $html = [];
        foreach ($blocks as $i => $b) {
            if ($only === null || in_array($b['id'], $only, true)) {
                $html[$b['id']] = '<div class="pb-e'.($b['hidden'] ? ' is-hidden' : '').'" data-e="'.e($b['id']).'">'.$this->renderer->block($b, $who, $this->renderer->place($blocks, $i), true).'</div>';
            }
        }

        return $html;
    }

    private function audience(Request $request): Audience
    {
        return new Audience($request->input('as') === 'me' ? $this->me($request) : null);
    }

    /** @return array{blocks: array<mixed>, look: mixed} */
    private function given(Request $request): array
    {
        abort_if(strlen($request->getContent()) > Pages::MAX_SIZE, 413);

        return ['blocks' => (array) $request->input('blocks'), 'look' => $request->input('look')];
    }

    private function taken(Page $page): JsonResponse
    {
        return response()->json(['editor' => $page->refresh()->load('editor:id,display_name')->editor?->display_name], 409);
    }

    /** @return array<string, mixed> */
    private function publishing(Page $page): array
    {
        $chosen = [];
        foreach (['title', 'slug', 'search_title', 'description', 'noindex', 'menu_name', 'share_picture', 'share_alt', 'audience', 'group_id'] as $key) {
            $chosen[$key] = $page->chosen($key);
        }
        if (! $page->isHome() && ! isset($page->waiting['in_menu'])) { // the menu builder may have put it in or taken it out since
            $chosen['menu_name'] = app(Pages::class)->whereInMenu($page) === null ? null : $chosen['menu_name'] ?? mb_substr((string) $chosen['title'], 0, 40);
        }
        $time = fn (mixed $at): ?string => $at === null ? null : Carbon::parse($at)->utc()->format('Y-m-d\TH:i:00\Z');

        // live_down: what's up now has a last day of its own, whatever is set for the next version.
        // first: what visitors see first instead, while a home page is up that isn't the front page.
        $front = HomeController::front(app(Settings::class));

        return $chosen + ['first' => $page->isHome() && $page->isLive() && $front !== 'page' ? $front : null, 'publish_at' => $time($page->publish_at), 'unpublish_at' => $time($page->chosen('unpublish_at')), 'live_down' => $page->isLive() ? $time($page->unpublish_at) : null];
    }

    /** @return array<int, string> */
    private function pictureUrls(mixed ...$in): array
    {
        $pictures = app(Pictures::class);
        $pictures->prime($in);
        $urls = [];
        foreach (Pictures::idsIn($in) as $id) {
            $urls[$id] = array_values($pictures->find(['pic' => $id])['urls'] ?? [''])[0];
        }

        return $urls;
    }

    /** A name the site has no drawing for shows none. */
    private function icon(Block $block): string
    {
        if (isset(Icons::PATHS[$block->icon()])) {
            return $block->icon();
        }
        Log::warning('The block "'.$block->type().'" asks for an icon that isn\'t there: '.$block->icon());

        return '';
    }

    private function me(Request $request): User
    {
        $me = $request->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
