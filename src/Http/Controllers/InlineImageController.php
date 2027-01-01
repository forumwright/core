<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\NotYet;
use Forumwright\Content\InlineImages;
use Forumwright\Content\PictureAccess;
use Forumwright\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pictures in a post's text: uploading one from the editor, and showing one to whoever may see its post. */
final class InlineImageController extends Controller
{
    public function store(Request $request, InlineImages $images, AccessResolver $access, NotYet $not): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->can($user, 'upload.create'), 403, $not->say($user, 'upload.create'));
        $request->validate(['picture' => ['required', 'file', 'image', 'max:10240']]);
        // Uploads not in a post yet (cleared after a day): plenty for writing, not a free picture host.
        abort_if(DB::table('inline_images')->where('user_id', $user->id)->whereNull('post_id')->whereNull('article_id')->count() >= InlineImages::MAX_UNPOSTED, 429, __('forumwright::messages.too_many_unposted'));

        return response()->json($images->store($user, $request->file('picture')), 201);
    }

    /** A link preview's picture: a public page's own picture, re-encoded and kept here, so it's public too. */
    public function preview(int $id, string $token): StreamedResponse
    {
        $path = DB::table('link_previews')->where('id', $id)->where('image_token', $token)->where('status', 'ready')->value('image_path');
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'public, max-age=2592000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    public function show(Request $request, int $id, string $token, PictureAccess $access): StreamedResponse
    {
        $row = DB::table('inline_images')->where('id', $id)->where('token', $token)->first();
        abort_unless($row !== null && $access->canSee($request->user() instanceof User ? $request->user() : null, $row), 404);
        $public = $access->canSee(null, $row);
        abort_unless(Storage::disk('local')->exists((string) $row->path), 404);

        return Storage::disk('local')->response((string) $row->path, null, [
            'Cache-Control' => $public ? 'public, max-age=86400' : 'private, max-age=3600', // it can be closed later: a day, and never "immutable"
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
