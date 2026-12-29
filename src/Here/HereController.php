<?php

namespace Forumwright\Here;

use Forumwright\Http\Controllers\AuthController;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Forumwright\Notifications\Inbox;
use Forumwright\Notifications\Notifier;
use Forumwright\Notifications\OwnList;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

/**
 * What a page of this community on another address may ask: the header as the member who is signed in here sees it, the bell's
 * list, and the few buttons in it. Connected stands in front and lets only connected addresses through.
 */
final class HereController extends Controller
{
    private const LATEST = 20;

    public function __construct(private readonly Who $who, private readonly OwnList $list, private readonly Notifier $notifier) {}

    public function header(Request $request): Response
    {
        [$user, $alive] = $this->who->ask($request) ?? [null, false];
        if ($user === null || ! self::within('here:', $user, 60)) {
            return response('', $user === null ? 204 : 429);
        }
        $confirmed = $user->hasVerifiedEmail();

        return response()->view('forumwright::partials.header', [
            'abroad' => $request->attributes->get('here.origin'), 'alive' => $alive && $confirmed, 'viewer' => $user,
            'siteName' => (string) app(Settings::class)->get('site.name', config('app.name')),
            'unread' => $confirmed ? app(Messenger::class)->unreadCount($user) : 0, 'bell' => $confirmed ? $this->notifier->unreadCount($user) : 0,
        ]);
    }

    public function notes(Request $request, Inbox $inbox): Response
    {
        $user = $this->reader($request);
        if ($user === null || ! self::within('here:', $user, 60)) {
            return response('', $user === null ? 204 : 429);
        }
        $rows = $this->list->shown($user)->cursorPaginate(self::LATEST, ['*'], 'cursor');
        $this->list->seen((new MemberNotification)->newCollection($rows->items()));

        return response()->view('forumwright::notifications.panel', ['abroad' => true, 'items' => $inbox->present($user, collect($rows->items())), 'rows' => $rows, 'unread' => $this->notifier->unreadCount($user), 'total' => $this->list->shown($user)->count()]);
    }

    /** One of the list's buttons. Only as JSON: then a browser always asks first whether the page may (Connected). */
    public function act(Request $request): JsonResponse
    {
        if (strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0])) !== 'application/json') {
            return response()->json([], 415);
        }
        $user = $this->reader($request);
        if ($user === null || ! self::within('here-do:', $user, 40)) {
            return response()->json([], $user === null ? 401 : 429);
        }
        [$what, $id, $at] = [$request->json('do'), $request->json('id'), $request->json('at')];
        $id = is_int($id) ? $id : 0;
        $until = is_int($at) && $at > 0 ? Carbon::createFromTimestamp(min($at, now()->getTimestamp())) : null;
        try {
            $done = match ($what) {
                'read' => $this->list->read($user, $id),
                'delete' => $this->list->delete($user, $id),
                'undo' => $this->list->undo($user, $id),
                'read-all' => $this->list->readAll($user, $until),
                'delete-all' => $this->list->deleteAll($user, $until),
                default => false,
            };
        } catch (ModelNotFoundException) {
            $done = false; // somebody else's, or gone
        }

        return $done === false ? response()->json([], 404) : response()->json(['bell' => $this->notifier->unreadCount($user)]);
    }

    /** Signing out from there leads through here, as a form: the same as on every page of ours, cookies and drafts included. */
    public function leave(Request $request): View
    {
        app(AuthController::class)->logout($request);
        $back = $request->input('back');

        return view('forumwright::here.left', ['back' => $request->attributes->get('here.origin').(is_string($back) && preg_match('~^/(?![/\\\\])[^\s\\\\]{0,500}$~D', $back) === 1 ? $back : '/')]);
    }

    /** Who may use the bell from there: a living session, and a confirmed address as in the community. */
    private function reader(Request $request): ?User
    {
        [$user, $alive] = $this->who->ask($request) ?? [null, false];

        return $alive && $user !== null && $user->hasVerifiedEmail() ? $user : null;
    }

    private static function within(string $what, User $user, int $most): bool
    {
        return RateLimiter::attempt($what.'member:'.$user->id, $most, fn (): bool => true) !== false;
    }
}
