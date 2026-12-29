<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Door\Door;
use Forumwright\Models\Page;
use Forumwright\Models\User;
use Forumwright\Pages\Audience;
use Forumwright\Pages\Design;
use Forumwright\Pages\Pages;
use Forumwright\Pages\Pictures;
use Forumwright\Pages\Renderer;
use Forumwright\Pages\Tune;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Built pages as people see them. */
final class PageController extends Controller
{
    /** What a visit needs: never the draft. */
    private const COLUMNS = ['id', 'kind', 'slug', 'title', 'drawn', 'version', 'audience', 'group_id', 'search_title', 'description', 'noindex', 'share_picture', 'share_alt', 'published_at'];

    public function __construct(private readonly Pages $pages, private readonly Renderer $renderer) {}

    public function show(Request $request, string $builtPage): View|RedirectResponse
    {
        $viewer = $request->user() instanceof User && ! app(Door::class)->outside() ? $request->user() : null;
        $page = $this->find($this->pages->index()['map'][$builtPage] ?? 0);
        abort_if($page === null, 404);
        if (! $this->pages->mayOpen($page, $viewer)) {
            // A visitor may just need to sign in; a member outside its group learns nothing about it.
            abort_if($viewer !== null || $page->audience === 'group', 404);

            return redirect()->guest(route('login'))->with('status', __('forumwright::pages.members_only'));
        }

        return $this->view($page, $viewer);
    }

    /** The home page for this visitor, or null when '/' shows them something else. */
    public function home(?User $viewer): ?View
    {
        $id = $this->pages->front($viewer);
        $page = $id === null ? null : $this->find($id);

        return $page !== null && $this->pages->mayOpen($page, $viewer) ? $this->view($page, $viewer) : null;
    }

    /** The draft, for whoever was given its signed link: as a signed-out visitor, and never for search engines. */
    public function preview(Request $request, int $page): View
    {
        $page = Page::query()->findOrFail($page); // only now: the signature has been checked
        abort_unless($page->preview_key !== null && hash_equals($page->preview_key, (string) $request->query('k')), 403); // turned off since
        Pages::asVisitor();
        $draft = ['blocks' => $page->blocks, 'look' => $page->look];

        return view('forumwright::pages.show', ['title' => $page->chosen('title'), 'heading' => $page->chosen('title'), 'noindex' => true, 'previewing' => true, 'noStage' => $page->isHome(), 'look' => $page->look, 'tuned' => Design::css($page->blocks, $page->look), 'fonts' => Tune::fonts($page->look, $page->blocks), 'html' => $this->renderer->preview($draft, new Audience), 'canonical' => $page->url()]);
    }

    private function find(int $id): ?Page
    {
        return Page::query()->whereNotNull('published_at')->find($id, self::COLUMNS);
    }

    private function view(Page $page, ?User $viewer): View
    {
        $html = $this->renderer->page($page, $viewer);
        $site = (string) app(Settings::class)->get('site.name', config('app.name'));
        $picture = $page->share_picture !== null ? ['pic' => $page->share_picture, 'alt' => $page->share_alt] : ($page->audience === 'everyone' ? $page->drawn['picture'] ?? null : null);
        $share = app(Pictures::class)->find($picture);

        return view('forumwright::pages.show', [
            'title' => $page->search_title ?? ($page->isHome() ? '' : $page->title),
            'heading' => $page->isHome() ? $site : $page->title,
            'description' => $page->description ?? ($page->isHome() ? (string) app(Settings::class)->get('site.tagline', '') : null),
            // What an owner typed for search engines stands as it is: no name behind the title, nothing cut.
            'titleAsIs' => $page->search_title !== null, 'descriptionAsIs' => $page->description !== null,
            'noStage' => $page->isHome(), // its opening can say it, if anyone should
            'canonical' => $page->url(),
            'noindex' => $page->noindex || $page->audience !== 'everyone',
            'look' => $page->drawn['look'] ?? null, 'tuned' => $page->drawn['css'] ?? '', 'fonts' => $page->drawn['fonts'] ?? [],
            // Put together here: Blade would read "@context" in a view as one of its own directives.
            'jsonLd' => $page->audience === 'everyone' && ($page->drawn['facts'] ?? []) !== [] ? ['@context' => 'https://schema.org', '@graph' => $page->drawn['facts']] : null,
            'html' => $html,
            'editPage' => $viewer?->can('pages.manage') ? $page->id : null,
        ] + ($share === null ? [] : ['ogImage' => url((string) end($share['urls'])), 'ogSize' => [$share['width'], $share['height']], 'ogAlt' => $picture['alt'] ?? null]));
    }
}
