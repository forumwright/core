<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Admin\Pages\BackupsAdmin;
use Forumwright\Admin\Pages\WhoGetsIn;
use Forumwright\Door\Door;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

/** What a visitor sees, for somebody who is let in: without signing out. The owner may also look before they decide. */
final class DoorController extends Controller
{
    public function __invoke(Request $request, Door $door, Settings $settings): Response
    {
        $me = $request->user();
        abort_unless($me instanceof User, 404);
        $owner = BackupsAdmin::isOwner($me);
        abort_unless($owner || $door->closed(), 404);
        if ($owner && in_array($kind = $request->query('kind'), [Door::OPEN, Door::MEMBERS, Door::WAITING], true)) {
            $door->suppose($kind, mb_substr((string) $request->string('line'), 0, 80), $request->query('front') === 'home', $request->boolean('ask'));
        }
        if ($request->boolean('bar')) {
            view()->share('fwSeeing', $owner && $request->query('from') === 'admin' ? WhoGetsIn::getUrl() : route('forumwright.home'));
        }
        $guard = Auth::getDefaultDriver();
        Pages::asVisitor(); // while it's drawn nobody is signed in
        try {
            if (! $door->closed()) {
                $page = app()->call([app(HomeController::class), '__invoke'], ['request' => $request]);
            } elseif (app(Pages::class)->window() !== null) {
                $door->stayOutside(true);
                $page = app(PageController::class)->home(null);
            }
            $html = ($page ?? null)?->render() ?? view('forumwright::door.show', ['why' => 'visitor', 'viewer' => null, 'waiting' => $door->waiting(), 'says' => $door->says(), 'home' => true])->render();
        } finally {
            $door->stayOutside(false);
            Auth::shouldUse($guard);
        }

        return response($html)->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
