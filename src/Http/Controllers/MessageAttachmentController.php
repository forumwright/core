<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Messaging\Messenger;
use Forumwright\Models\Message;
use Forumwright\Models\Participant;
use Forumwright\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A message's picture, only for the people in that conversation (never public, never cached by proxies). */
final class MessageAttachmentController extends Controller
{
    public function __invoke(Request $request, Message $message, Messenger $messenger): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $message->attachment_path && $message->deleted_at === null, 404);
        $me = $messenger->participant($user, $message->conversation()->firstOrFail());
        abort_if($me === null || $me->state === Participant::LEFT, 404);
        abort_unless(Storage::disk('local')->exists($message->attachment_path), 404);

        return Storage::disk('local')->response($message->attachment_path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
