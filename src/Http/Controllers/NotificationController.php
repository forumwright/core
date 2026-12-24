<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Forumwright\Notifications\Inbox;
use Forumwright\Notifications\Notifier;
use Forumwright\Notifications\OwnList;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;

/**
 * A member's notifications: the page, and the same list for the bell's drop-down. Looking at the list marks nothing
 * read. Every button is an ordinary form; asked by our script, it answers with the bell's new number instead of a page.
 */
final class NotificationController extends Controller
{
    private const PER_PAGE = 40;

    /** How many the drop-down shows; the page has the rest. */
    private const LATEST = 20;

    public function __construct(private readonly OwnList $list, private readonly Notifier $notifier) {}

    public function index(Request $request, Inbox $inbox): View
    {
        $user = self::user($request);
        $rows = $this->list->shown($user)->cursorPaginate(self::PER_PAGE, ['*'], 'cursor');
        $this->looked($request, $rows);

        return view('forumwright::notifications.index', ['items' => $inbox->present($user, collect($rows->items())), 'rows' => $rows, 'ask' => $request->boolean('clear')] + $this->numbers($user));
    }

    /** The drop-down's contents, asked for when the bell is opened and never before. */
    public function latest(Request $request, Inbox $inbox): Response
    {
        $user = self::user($request);
        $rows = $this->list->shown($user)->cursorPaginate(self::LATEST, ['*'], 'cursor');
        $this->looked($request, $rows);

        return response()->view('forumwright::notifications.panel', ['items' => $inbox->present($user, collect($rows->items())), 'rows' => $rows] + $this->numbers($user))->header('Cache-Control', 'no-store');
    }

    public function read(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->list->read(self::user($request), $id);

        return $this->done($request);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $this->list->readAll(self::user($request), self::until($request));

        return $this->done($request);
    }

    public function destroy(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->list->delete(self::user($request), $id);

        return $this->done($request, ['notification_deleted' => $id]);
    }

    public function undo(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $back = $this->list->undo(self::user($request), $id);
        abort_if(! $back && $request->expectsJson(), 404);

        return $this->done($request, $back ? [] : ['status' => __('forumwright::notifications.failed')]);
    }

    public function destroyAll(Request $request): JsonResponse|RedirectResponse
    {
        $this->list->deleteAll(self::user($request), self::until($request));

        return $request->expectsJson() ? $this->done($request) : redirect()->route('forumwright.notifications');
    }

    /** One-click unsubscribe from the email digest (a signed link in every digest). */
    public function stopDigest(Request $request, int $user): View
    {
        User::query()->whereKey($user)->update(['notify_digest' => 'off']);

        return view('forumwright::notifications.stopped');
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /** @param CursorPaginator<int, MemberNotification> $rows */
    private function looked(Request $request, CursorPaginator $rows): void
    {
        // A browser fetching the page ahead of a click isn't someone looking at it.
        if (! str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')) {
            $this->list->seen((new MemberNotification)->newCollection($rows->items()));
        }
    }

    /** @return array{unread: int, total: int} */
    private function numbers(User $user): array
    {
        return ['unread' => $this->notifier->unreadCount($user), 'total' => $this->list->shown($user)->count()];
    }

    /** When the list they pressed the button in was made. */
    private static function until(Request $request): ?Carbon
    {
        $at = $request->integer('at');

        return $at > 0 ? Carbon::createFromTimestamp(min($at, now()->getTimestamp())) : null;
    }

    /** @param array<string, mixed> $flash */
    private function done(Request $request, array $flash = []): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['bell' => $this->notifier->unreadCount(self::user($request))])->header('Cache-Control', 'no-store')
            : back(fallback: route('forumwright.notifications'))->with($flash);
    }
}
