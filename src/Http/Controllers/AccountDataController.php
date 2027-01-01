<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Access\LastOwner;
use Forumwright\Joining\Answers;
use Forumwright\Members\AccountExport;
use Forumwright\Members\Anonymizer;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Settings → Your data: download everything you've posted, or erase your account. */
final class AccountDataController extends Controller
{
    public function show(Request $request, AccountExport $exports, Answers $answers): View
    {
        /** @var User $me */
        $me = $request->user();

        return view('forumwright::settings.data', ['export' => $exports->latest($me), 'viewer' => $me, 'lastAdmin' => $this->lastAdmin($me), 'lastOwner' => app(LastOwner::class)->is($me), 'joining' => $answers->of($me, $me)]);
    }

    public function export(Request $request, AccountExport $exports): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();
        $exports->request($me);

        return redirect()->route('forumwright.settings.data')->with('status', __('forumwright::members.export_started'));
    }

    public function download(Request $request, AccountExport $exports): StreamedResponse
    {
        /** @var User $me */
        $me = $request->user();
        $row = $exports->latest($me);
        abort_unless($row !== null && $row->status === 'ready' && $row->expires_at > now() && Storage::disk('local')->exists((string) $row->path), 404);

        return Storage::disk('local')->download((string) $row->path, 'forumwright-'.$me->handle.'-'.substr((string) $row->ready_at, 0, 10).'.zip');
    }

    public function erase(Request $request, Anonymizer $anonymizer): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();
        $data = $request->validate(['password' => ['required', 'string'], 'posts' => ['required', 'in:keep,remove'], 'confirm' => ['accepted']]);
        if (! Hash::check($data['password'], $me->getAuthPassword())) {
            throw ValidationException::withMessages(['password' => __('forumwright::members.erase_wrong_password')]);
        }
        app(LastOwner::class)->stays($me, 'password');
        if ($this->lastAdmin($me)) {
            throw ValidationException::withMessages(['password' => __('forumwright::members.erase_last_admin')]);
        }
        $anonymizer->anonymize($me, $data['posts'] === 'remove', 'self');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('status', __('forumwright::members.erased'));
    }

    /** The only member who runs the site (opening the admin isn't enough) can't erase themselves: the site would have nobody to run it. */
    private function lastAdmin(User $me): bool
    {
        if (! $me->can('settings.manage')) {
            return false;
        }

        // Only members whose roles mention the admin (a few rows), each confirmed by the full permission check.
        $candidates = User::query()->whereNull('anonymized_at')->whereNull('suspended_at')->whereKeyNot($me->id)
            ->whereIn('id', DB::table('role_user')->select('user_id')->whereIn('role_id', DB::table('role_permissions')->select('role_id')->where('permission', 'settings.manage')
                ->union(DB::table('roles')->select('id')->where('grants_all', true))))
            ->limit(50)->get();

        return $candidates->doesntContain(fn (User $u) => $u->can('settings.manage'));
    }
}
