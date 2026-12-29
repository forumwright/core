<?php

namespace Forumwright\Live;

use Closure;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Throwable;

/**
 * Extra parts of the live check: for a thread page, or for any page of a signed-in member (the page fires "fw:pulse" with
 * the answer). Extensions and Pro add a collector; each returns keys of its own. One that throws is logged and skipped,
 * never the whole check.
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

    /** @var list<array{Closure(Request, User): array<string, mixed>, Closure(User): ?Builder}> */
    private array $member = [];

    /**
     * @param  Closure(Request, ?User, Post): array<string, mixed>  $collector
     * @param  (Closure(Request, ?User, int): (array<string, Builder>|null))|null  $signs  the thread's number, before anyone asked whether they may see it: count, and tell nothing
     */
    public function onThread(Closure $collector, ?Closure $signs = null): void
    {
        $this->thread[] = [$collector, $signs];
    }

    /**
     * On every page of every signed-in member, every 15 seconds. So here the collector runs only while there's something
     * for this member, and what says so is part of the question the check asks anyway: one look by a key.
     *
     * @param  Closure(Request, User): array<string, mixed>  $collector
     * @param  Closure(User): ?Builder  $quiet  answers 1 while there's nothing, 0 to run the collector; null while the feature is off
     */
    public function onMember(Closure $collector, Closure $quiet): void
    {
        $this->member[] = [$collector, $quiet];
    }

    /**
     * @param  int  $post  0: not a thread page
     * @param  User|null  $member  signed in, with a confirmed address
     * @return array<string, Builder>|null null: the collectors have to run
     */
    public function signs(Request $request, ?User $viewer, int $post, ?User $member = null): ?array
    {
        $ask = $post > 0 ? array_map(fn (array $t) => $t[1] === null ? null : fn () => $t[1]($request, $viewer, $post), $this->thread) : [];
        foreach ($member === null ? [] : $this->member as $i => [, $quiet]) {
            $ask['m'.$i] = fn () => array_filter([self::LATELY => $quiet($member)]);
        }
        $out = [];
        foreach ($ask as $i => $signs) {
            try {
                $these = $signs === null ? null : $signs();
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
        return self::collect($this->thread, $request, $viewer, $post);
    }

    /**
     * @param  array<string, mixed>  $answers  to signs()
     * @return array<string, mixed>
     */
    public function member(Request $request, User $member, array $answers): array
    {
        return self::collect(array_filter($this->member, fn (int $i) => (int) ($answers[self::LATELY.'_m'.$i] ?? 1) === 0, ARRAY_FILTER_USE_KEY), $request, $member);
    }

    /**
     * @param  array<int, array{Closure, Closure|null}>  $collectors
     * @return array<string, mixed>
     */
    private static function collect(array $collectors, mixed ...$with): array
    {
        $out = [];
        foreach ($collectors as [$collect]) {
            try {
                $out += $collect(...$with);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $out;
    }
}
