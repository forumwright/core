<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\Approvals;
use Forumwright\Door\Door;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Groups;
use Forumwright\Groups\InviteEnded;
use Forumwright\Groups\Invites;
use Forumwright\Groups\JoinGates;
use Forumwright\Groups\JoinRedirect;
use Forumwright\Joining\Questions;
use Forumwright\Models\Group;
use Forumwright\Models\GroupInvite;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** The group's link, /i/…, and the answers to an invitation. Opening it never changes who's in: mail scanners and previews open everything. */
final class InviteController extends Controller
{
    /** Session key: they came with this link and have no account yet, or aren't signed in. */
    public const CAME = 'group_invite';

    public function __construct(private readonly Invites $invites, private readonly GroupAccess $groups, private readonly AccessResolver $access, private readonly Approvals $approvals) {}

    public function show(Request $request, string $code): Response
    {
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $link = $this->invites->byCode($code);
        $group = $link?->group;
        if ($link === null || $group === null) {
            return $this->ended();
        }
        $outside = app(Door::class)->outside(); // the community is closed to them: nothing about the group, nor who invites
        if ($viewer !== null) {
            $m = $this->groups->membership($viewer, $group);
            if ($m?->state === 'active') {
                return redirect()->to($group->url());
            }
            if ($m?->state === GroupMember::BLOCKED || (! $outside && ! $this->access->can($viewer, 'forum.view', $group))) {
                return $this->ended(); // the same as for everyone: nobody's told that they're kept out
            }
            if (! $viewer->hasVerifiedEmail() || $viewer->awaiting_approval_at !== null) {
                $this->invites->keep($viewer, $link); // the page says that it waits for them
            }
        } else {
            $request->session()->put(self::CAME, $code);
            app(Questions::class)->spare(Questions::INVITED); // the owner's own questions on the sign-up form. Who says yes to new members still does
            redirect()->setIntendedUrl(route('forumwright.invite', $code)); // back here after signing in
        }

        return $this->private(response()->view('forumwright::groups.invitation', [
            // Only members read this site: a guest learns that there's an invitation, not to what.
            'group' => ! $outside && ($viewer !== null || $this->access->can(null, 'forum.view', $group)) ? $group : null,
            'viewer' => $viewer, 'invite' => $link, 'code' => $code, 'signUps' => $this->approvals->signUpsOpen(), 'pay' => app(JoinGates::class)->label($group),
        ]));
    }

    /** Yes, with the link. */
    public function join(Request $request, string $code, Groups $groups): Response
    {
        $link = $this->invites->byCode($code);

        return $link?->group === null ? $this->ended() : $this->yes($request, $groups, $link->group, $link);
    }

    /** Yes, no, never again, or a report, to an invitation by name. */
    public function answer(Request $request, Group $group, Groups $groups): Response
    {
        $me = $request->user();
        abort_unless($me instanceof User, 403);
        abort_unless($this->groups->mayRead($me, $group), 404); // not there for them: its name isn't either
        $answer = $request->validate(['answer' => ['required', 'in:yes,no,never,report']])['answer'];
        if ($answer !== 'yes') {
            if ($answer !== 'report' || ! $this->invites->report($me, $group)) {
                $this->invites->decline($me, $group, $answer !== 'no');
            }

            return redirect()->to(route('forumwright.groups'))->with('status', __('forumwright::groups.invite_said_'.$answer, ['group' => $group->name]));
        }

        return $this->invites->open($me, $group) === null && ! $this->groups->isMember($me, $group) ? $this->ended() : $this->yes($request, $groups, $group, null);
    }

    private function yes(Request $request, Groups $groups, Group $group, ?GroupInvite $link): Response
    {
        $me = $request->user();
        abort_unless($me instanceof User, 403);
        try {
            $groups->join($me, $group, link: $link);
        } catch (JoinRedirect $go) {
            return redirect()->away($go->url);
        } catch (InviteEnded|AuthorizationException) {
            return $this->ended();
        } catch (ValidationException $e) {
            return back()->with('status', (string) collect($e->errors())->flatten()->first());
        }

        return redirect()->to($group->url())->with('status', __('forumwright::groups.invite_in', ['group' => $group->name]));
    }

    private function ended(): Response
    {
        return $this->private(response()->view('forumwright::groups.invitation-ended')); // not 410: Livewire leaves its script out of anything but a 200, and the chat on the page would break
    }

    private function private(Response $response): Response
    {
        $response->headers->add(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'same-origin']);

        return $response;
    }
}
