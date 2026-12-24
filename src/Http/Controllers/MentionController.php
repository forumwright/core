<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** The editor's @ list: members whose handle or name starts with what was typed, people you follow first. */
final class MentionController extends Controller
{
    private const LIMIT = 6;

    public function suggest(Request $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $q = trim(ltrim((string) $request->query('q', ''), '@'));
        if (mb_strlen($q) > 30 || preg_match('/[%_\\\\]/', $q)) {
            return response()->json([]);
        }
        $blocked = DB::table('user_blocks')->where('blocker_id', $viewer->id)->pluck('blocked_id')
            ->merge(DB::table('user_blocks')->where('blocked_id', $viewer->id)->pluck('blocker_id'))->all();
        $people = User::query()->active()->fromHere()->whereNotNull('email_verified_at')->where('users.id', '<>', $viewer->id)
            ->when($blocked !== [], fn ($w) => $w->whereNotIn('users.id', $blocked))
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('handle', 'like', $q.'%')->orWhere('display_name', 'like', $q.'%')))
            ->leftJoin('follows', fn ($j) => $j->on('follows.followee_id', '=', 'users.id')->where('follows.follower_id', $viewer->id))
            ->orderByRaw('case when '.DB::getQueryGrammar()->wrap('follows.follower_id').' is null then 1 else 0 end')
            ->orderByDesc('users.followers_count')->orderBy('users.handle')
            ->limit(self::LIMIT)->get(['users.id', 'users.handle', 'users.display_name', 'users.avatar_path']);

        return response()->json($people->map(fn (User $u) => [
            'handle' => $u->handle, 'name' => $u->display_name, 'avatar' => $u->avatarUrl(), 'initials' => $u->initials(),
        ])->values());
    }
}
