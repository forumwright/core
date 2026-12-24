<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Turns message emails off from a signed link. The signature is the permission, so no sign-in is needed. */
final class UnsubscribeController extends Controller
{
    public function show(Request $request, User $user): View
    {
        return view('forumwright::unsubscribe', ['user' => $user, 'done' => ! $user->notify_message_email, 'action' => $request->fullUrl()]);
    }

    public function store(Request $request, User $user): View
    {
        $user->forceFill(['notify_message_email' => false])->save();

        return view('forumwright::unsubscribe', ['user' => $user, 'done' => true, 'action' => $request->fullUrl()]);
    }
}
