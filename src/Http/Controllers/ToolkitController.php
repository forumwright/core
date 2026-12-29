<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Forumwright;
use Forumwright\Models\User;
use Forumwright\View\Icons;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/** The toolkit's gallery, for people who build extensions: every part at work, with the code that made it. */
final class ToolkitController extends Controller
{
    /** Heading => what it says under it => part => [what it can do, whether it needs the full width]. The examples are files, shown as they are run. */
    public const PARTS = [
        'Buttons and labels' => ['For actions, states and people.', [
            'button' => ['Four looks, two sizes, an icon, a busy state', true], 'badge' => ['Four tones', false], 'avatar' => ['Any size, with who’s online', false],
        ]],
        'Forms' => ['Label, help and error are tied together for screen readers. Two forms on one page need different field names; two fields with one name need an id each.', [
            'field' => ['With input: label, help and error in one', false], 'select' => ['And textarea: the phone’s own picker, never zooms in', false],
            'switch' => ['On or off, right away', false], 'choice' => ['Pick one, or several', false],
            'time-zone' => ['By city or country, with the time there', false],
        ]],
        'Page and content' => ['The frame around what an extension shows.', [
            'page' => ['Title, way back, main action', false], 'card' => ['A box with a title and an action', false], 'table' => ['Turns into cards where there’s no room', true],
            'tabs' => ['Arrow keys work; what doesn’t fit goes to a second row', false], 'pages' => ['Page numbers under a list', false],
        ]],
        'Messages and choices' => ['What happened, what’s next, are you sure.', [
            'notice' => ['Info, done, problem', false], 'dialog' => ['Slides up from the bottom on phones', false], 'form' => ['A dialog can hold a form', false],
            'menu' => ['Opens upwards near the bottom', false], 'menu-link' => ['A row for a menu; it always has an icon', false], 'empty' => ['Never a blank page', false], 'toast' => ['A small function, not a tag', false],
        ]],
        'In the admin' => ['Every admin page begins with the band: how things stand, one main button, up to four rings. Then cards. A page that brings no band gets a plain one, with only your extension’s name. Its styles are only on admin pages.', [
            'admin-hero' => ['Every admin page begins with this. One per page, always the same height', true],
            'admin-page' => ['A whole settings page: the band, a card, the form, Save', true],
        ]],
    ];

    public function __invoke(): View
    {
        Gate::authorize('admin.access');
        // As an extension does it, with (new Extend\View)->icons().
        Icons::add('recipes', ['pot' => 'M5 10h14v6a4 4 0 0 1-4 4H9a4 4 0 0 1-4-4zM3 10h18M9 6c0-1.5 1.5-1.5 1.5-3M13.5 6c0-1.5 1.5-1.5 1.5-3']);
        $people = [];
        foreach (['Maya', 'Tom', 'Priya', 'Leo'] as $name) {
            // Made up for the page, never saved.
            $people[strtolower($name)] = (new User)->forceFill(['display_name' => $name, 'handle' => strtolower($name), 'last_seen_at' => now(), 'online_to' => 'everyone', 'show_online' => true]);
        }
        $example = fn (string $part) => trim((string) file_get_contents(Forumwright::path("resources/views/gallery/examples/{$part}.blade.php")));
        $code = ['icon' => $example('icon')];
        foreach (self::PARTS as [, $parts]) {
            foreach (array_keys($parts) as $part) {
                $code[$part] = $example($part);
            }
        }
        // Filament draws a page in the admin only, so here it's drawn with the toolkit. The code is a real page's, and a test opens it.
        $code['admin-page'] = trim((string) file_get_contents(Forumwright::path('resources/views/gallery/admin-page/RecipesSettings.php')))
            ."\n\n{{-- resources/views/admin/settings.blade.php --}}\n".trim((string) file_get_contents(Forumwright::path('resources/views/gallery/admin-page/views/admin/settings.blade.php')));

        return view('forumwright::gallery.index', $people + [
            'sections' => self::PARTS, 'code' => $code, 'icons' => array_keys(Icons::PATHS),
            'recipes' => [
                ['title' => 'Lemon and thyme chicken', 'author' => $people['maya'], 'state' => 'Published', 'tone' => 'ok', 'views' => 1284],
                ['title' => 'Sunday flatbreads', 'author' => $people['tom'], 'state' => 'New', 'tone' => 'accent', 'views' => 312],
                ['title' => 'Smoky bean stew', 'author' => $people['priya'], 'state' => 'Draft', 'tone' => 'neutral', 'views' => 0],
            ],
            'pages' => new LengthAwarePaginator([], 120, 10, max(1, min(12, (int) request()->query('page', '4'))), ['path' => route('forumwright.toolkit')]),
        ]);
    }
}
