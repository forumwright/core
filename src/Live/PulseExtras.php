<?php

namespace Forumwright\Live;

use Closure;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Throwable;

/**
 * Extra parts of the live check for a thread page (the page fires "fw:pulse" with the answer). Extensions and Pro add
 * a collector; each returns keys of its own. One that throws is logged and skipped, never the whole check.
 *
 * A collector alone runs on every check. With $signs it runs only when something changed: small questions, one value each
 * (a count, a newest number), that go into the one question every check asks. One named "lately" counts what the collector
 * did lately: while it's 0 the collector runs, whatever else changed. Null instead of questions: run now.
 */
final class PulseExtras
{
    public const LATELY = 'lately';

    /** @var list<array{Closure(Request, ?User, Post): array<string, mixed>, (Closure(Request, ?User, int): (array<string, Builder>|null))|null}> */
    private array $thread = [];

    /**
     * @param  Closure(Request, ?User, Post): array<string, mixed>  $collector
     * @param  (Closure(Request, ?User, int): (array<string, Builder>|null))|null  $signs  the thread's number, before anyone asked whether they may see it: count, and tell nothing
     */
    public function onThread(Closure $collector, ?Closure $signs = null): void
    {
        $this->thread[] = [$collector, $signs];
    }

    /** @return array<string, Builder>|null null: the collectors have to run */
    public function signs(Request $request, ?User $viewer, int $post): ?array
    {
        $out = [];
        foreach ($this->thread as $i => [, $signs]) {
            try {
                $these = $signs === null ? null : $signs($request, $viewer, $post);
            } catch (Throwable $e) {
                report($e);
                $these = null;
            }
            if ($these === null) {
                return null;
            }
            foreach ($these as $name => $question) {
                $out[$name.'_'.$i] = $question;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $answers */
    public static function due(array $answers): bool
    {
        foreach ($answers as $name => $n) {
            if (str_starts_with($name, self::LATELY) && (int) $n === 0) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    public function thread(Request $request, ?User $viewer, Post $post): array
    {
        $out = [];
        foreach ($this->thread as [$collect]) {
            try {
                $out += $collect($request, $viewer, $post);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $out;
    }
}
