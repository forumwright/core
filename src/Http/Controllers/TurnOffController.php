<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Admin\Pages\BackupsAdmin;
use Forumwright\Extensions\ExtensionManager;
use Forumwright\Extensions\Installs;
use Forumwright\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** "Turn it off", on the page an extension broke. Only for the owner, who gets that button (Errors\ErrorPage). */
final class TurnOffController extends Controller
{
    public function __invoke(Request $request, ExtensionManager $extensions, Installs $installs, string $id): RedirectResponse
    {
        $me = $request->user();
        $ext = $extensions->all()[$id] ?? null;
        abort_unless($me instanceof User && BackupsAdmin::isOwner($me) && $ext !== null, 404);
        $installs->turnOff($id, 'on an error page');

        // Not back: the broken page may have been the extension's own, and is gone with it.
        return redirect()->route('forumwright.home')->with('status', __('forumwright::errors.turned_off', ['name' => $ext->name]));
    }
}
