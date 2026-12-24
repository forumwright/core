<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Forum\PostAccess;
use Forumwright\Mail\Inbound\Receiver;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** "Was this you?" Replies that came by email from an address we couldn't tie to the member. */
final class WaitingRepliesController extends Controller
{
    public function index(Request $request, Receiver $receiver, PostAccess $access): View
    {
        /** @var User $me */
        $me = $request->user();
        $rows = DB::table('mail_waiting')->where('user_id', $me->id)->orderByDesc('id')->get();

        return view('forumwright::settings.waiting-replies', ['rows' => $rows, 'posts' => $access->known($me, $rows->pluck('post_id')->filter()->unique()->values()->all()), 'days' => Receiver::WAIT_DAYS, 'full' => $rows->whereNull('post_id')->count() >= Receiver::MAX_WAITING['starts'] || $rows->whereNotNull('post_id')->count() >= Receiver::MAX_WAITING['replies'], 'accepted' => $receiver->accepted($me)]);
    }

    public function stopAccepting(Request $request, Receiver $receiver): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();
        $receiver->stopAccepting($me, $request->string('email')->toString());

        return redirect()->route('forumwright.replies.waiting')->with('status', __('forumwright::inbound.accepted_removed'));
    }

    public function decide(Request $request, Receiver $receiver, int $id): RedirectResponse
    {
        /** @var User $me */
        $me = $request->user();
        $back = redirect()->route('forumwright.replies.waiting');
        if (! $request->boolean('yes')) {
            $receiver->discard($me, $id);

            return $back->with('status', __('forumwright::inbound.waiting_deleted'));
        }
        try {
            $post = $receiver->confirm($me, $id, $request->boolean('always'));
        } catch (AuthorizationException|ValidationException $e) {
            return $back->withErrors(['reply' => Receiver::why($e)]);
        }

        return redirect()->to($post->url())->with('status', __('forumwright::inbound.waiting_posted'));
    }
}
