<?php

namespace Forumwright\Live;

use Closure;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Http\Request;
use Throwable;

/**
 * Extra parts of the live poll for a thread page (the page fires "fw:pulse" with the answer). Extensions and Pro add
 * a collector; each returns keys of its own. One that throws is logged and skipped, never the whole poll.
 */
final class PulseExtras
{
    /** @var list<Closure(Request, ?User, Post): array<string, mixed>> */
    private array $thread = [];

    /** @param Closure(Request, ?User, Post): array<string, mixed> $collector */
    public function onThread(Closure $collector): void
    {
        $this->thread[] = $collector;
    }

    /** @return array<string, mixed> */
    public function thread(Request $request, ?User $viewer, Post $post): array
    {
        $out = [];
        foreach ($this->thread as $c) {
            try {
                $out += $c($request, $viewer, $post);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $out;
    }
}
