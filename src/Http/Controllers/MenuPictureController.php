<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Menu\Drafts;
use Forumwright\Menu\GroupNames;
use Forumwright\Menu\Menus;
use Forumwright\Menu\Pretend;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The menu builder's picture: the real header with the draft in it, as a visitor or somebody else would see it. */
final class MenuPictureController
{
    public function __invoke(Request $request, Drafts $drafts, Menus $menus, GroupNames $names, Settings $settings): Response
    {
        $me = $request->user();
        abort_unless($me instanceof User, 403);
        $which = $request->string('which')->toString() === 'footer' ? 'footer' : 'header';
        $menu = $drafts->open()['menus'][$which];
        $who = Pretend::from($request->string('as', 'guest')->toString());
        $items = $menu === null ? null : $menus->tried($which, ['list' => $names->leaveOut($menus->known($which, $menu['list']), $me)] + $menu, $who->as, $who->in);
        if ($who->as === null) {
            Pages::asVisitor(); // everything else in the header, extensions' own things too
        }

        return response()->view('forumwright::admin.menu-picture', [
            'which' => $which, 'tried' => ['items' => $items, 'beside' => $menu['beside'] ?? []], 'viewer' => $which === 'footer' ? $who->as : auth()->user(), 'siteName' => (string) $settings->get('site.name', config('app.name')), 'unread' => 0, 'bell' => 0,
            'dark' => $request->string('dark')->toString(),
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
