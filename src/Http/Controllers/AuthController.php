<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Mail\Delivery;
use Forumwright\Mail\Owed;
use Forumwright\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

final class AuthController extends Controller
{
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('forumwright.home');
    }

    public function verifyNotice(Request $request): View|RedirectResponse
    {
        $link = in_array($request->session()->get('link'), ['late', 'other'], true) ? (string) $request->session()->get('link') : null; // they came from one that doesn't work
        if ($request->user()?->hasVerifiedEmail()) {
            $home = redirect()->route('forumwright.profile', $request->user()->handle);

            return $link === null ? $home : $home->with('status', __('forumwright::auth.verified_'.$link, ['email' => $request->user()->email]));
        }

        return view('forumwright::auth.verify', ['link' => $link, 'waits' => $request->user() !== null && app(Owed::class)->waits($request->user(), Owed::CONFIRM)]);
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! hash_equals((string) $user->getKey(), $id) || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->route('verification.notice')->with('link', 'other'); // another account's, or for an address they had before
        }
        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->route('forumwright.profile', $user->handle)->with('status', __('forumwright::auth.verified'));
    }

    public function resend(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('status', __(match (true) {
            app(Owed::class)->waits($user, Owed::CONFIRM) => 'forumwright::auth.verification_waits',
            app(Delivery::class)->lastFailed || $user->refresh()->email_problem === 'gone' => 'forumwright::auth.verification_failed',
            default => 'forumwright::auth.verification_sent',
        }));
    }
}
