<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Federation\Documents;
use Forumwright\Federation\Fed;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pasting a member's profile or a discussion into Mastodon's search: it asks for ActivityPub, and gets the actor or
 * the note at the same address. Browsers are untouched.
 */
final class ActivityPubNegotiation
{
    public function __construct(private readonly Fed $fed, private readonly Documents $docs) {}

    public function handle(Request $request, Closure $next): Response
    {
        $accept = (string) $request->header('Accept', '');
        if (! $this->fed->enabled() || ! (str_contains($accept, 'application/activity+json') || str_contains($accept, 'application/ld+json'))) {
            return $next($request);
        }
        $doc = null;
        if (($handle = $request->route('handle')) !== null && ($u = User::query()->where('handle', (string) $handle)->first()) && $this->fed->shares($u)) {
            $doc = $this->docs->person($u);
        } elseif (($post = $request->route('post')) !== null && ($p = Post::query()->with(['author', 'group', 'images'])->find((int) strtok((string) $post, '-'))) && $this->docs->publishable($p)) {
            $doc = ['@context' => $this->docs->context()] + $this->docs->note($p);
        }

        return $doc === null ? $next($request)
            : response()->json($doc, 200, ['Content-Type' => Fed::CTYPE, 'Vary' => 'Accept'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
