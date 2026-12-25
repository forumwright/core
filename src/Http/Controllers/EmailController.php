<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Access\NewPassword;
use Forumwright\Mail\BounceReports;
use Forumwright\Mail\Delivery;
use Forumwright\Mail\Owed;
use Forumwright\Members\EmailAddress;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Settings → Email and password: what you sign in with. Open to people who haven't confirmed theirs (it may be mistyped). */
final class EmailController extends Controller
{
    public function show(Request $request): View
    {
        return view('forumwright::settings.email', ['me' => $request->user()]);
    }

    public function store(Request $request, EmailAddress $address): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();
        $data = $request->validate(['email' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:1000']]);
        if (! Hash::check($data['password'], $me->getAuthPassword())) {
            throw ValidationException::withMessages(['password' => __('forumwright::members.email_wrong_password')]);
        }
        $sent = $address->ask($me, $data['email']);

        return redirect()->route('forumwright.settings.email')->with('status', __('forumwright::members.'.($sent ? 'email_link_sent' : (app(Owed::class)->waits($me, Owed::CONFIRM, Owed::NEW_ADDRESS) ? 'email_link_waits' : 'email_link_failed')), ['email' => $me->pending_email ?? $me->email]));
    }

    public function password(Request $request, NewPassword $new): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:1000'],
            'new_password' => ['required', 'string', Password::min(10), 'max:1000', 'different:current_password'],
        ], ['new_password.different' => __('forumwright::members.password_same')], ['new_password' => __('forumwright::auth.new_password')]);
        if (! Hash::check($data['current_password'], $me->getAuthPassword())) {
            throw ValidationException::withMessages(['current_password' => __('forumwright::members.email_wrong_password')]);
        }
        $new->set($me, $data['new_password']);

        return redirect()->route('forumwright.settings.email')->with('status', __('forumwright::members.password_done'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->user()?->forceFill(['pending_email' => null])->save();

        return redirect()->route('forumwright.settings.email')->with('status', __('forumwright::members.email_canceled'));
    }

    public function confirm(Request $request, EmailAddress $address, int $id, string $hash): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();
        $back = redirect()->route('forumwright.settings.email');
        if ($me->id !== $id || $me->pending_email === null || ! hash_equals(sha1($me->pending_email), $hash)) {
            return $back->with('status', __('forumwright::members.email_link_old'));
        }
        try {
            $address->confirm($me);
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors());
        }

        return $back->with('status', __('forumwright::members.email_changed', ['email' => $me->email]));
    }

    /** "Send them again", after they marked one as spam. Never undoes a mailbox that doesn't exist. */
    public function again(Request $request, Delivery $delivery, BounceReports $reports): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();
        if ($me->email_problem === 'spam') {
            $delivery->tryAgain($me);
            if (! $reports->release($me->email)) {
                $done = __('forumwright::members.email_spam_maybe');
            }
        }

        return redirect()->route('forumwright.settings.notifications')->with('status', $done ?? __('forumwright::members.email_spam_done'));
    }
}
