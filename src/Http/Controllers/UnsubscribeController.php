<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Turns message emails off from a signed link. The signature is the permission, so no sign-in is needed. It takes the number and looks the member up itself: Laravel would do that before the signature is checked, and tell anybody which numbers exist. */
final class UnsubscribeController extends Controller
{
    public function show(Request $request, int $user): View
    {
        $user = User::query()->findOrFail($user);

        return view('forumwright::unsubscribe', ['user' => $user, 'done' => ! $user->notify_message_email, 'action' => $request->fullUrl()]);
    }

    public function store(Request $request, int $user): View
    {
        $user = User::query()->findOrFail($user);
        $user->forceFill(['notify_message_email' => false])->save();

        return view('forumwright::unsubscribe', ['user' => $user, 'done' => true, 'action' => $request->fullUrl()]);
    }
}
