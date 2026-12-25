<?php

namespace Forumwright\Members;

use Closure;
use Forumwright\Access\AuditLog;
use Forumwright\Models\User;

/**
 * Members who pay for something here, for the places that shut someone out: whoever suspends them hears of it, and can
 * end it there. What sells memberships answers (Forumwright Pro's paid groups); without it nobody pays.
 */
final class Payers
{
    /** @var (Closure(User): list<array{line: string, running: bool}>)|null */
    private ?Closure $of = null;

    /** @var (Closure(User): list<string>)|null */
    private ?Closure $end = null;

    /** @var (Closure(User): ?string)|null */
    private ?Closure $link = null;

    private bool $ending = false;

    public function __construct(private readonly AuditLog $log) {}

    /**
     * @param  Closure(User): list<array{line: string, running: bool}>  $of  what they pay for; running: it goes on until somebody ends it
     * @param  Closure(User): list<string>  $end  ends what runs, today, and tells them; the names of what ended
     * @param  Closure(User): ?string  $link  where they can cancel without signing in
     */
    public function answer(Closure $of, Closure $end, Closure $link): void
    {
        [$this->of, $this->end, $this->link] = [$of, $end, $link];
    }

    /** @return array{count: int, lines: list<string>} how many run, and a line for each (also for what ends by itself) */
    public function of(User $member): array
    {
        $all = $this->of === null ? [] : ($this->of)($member);

        return ['count' => count(array_filter($all, fn (array $a) => $a['running'])), 'lines' => array_column($all, 'line')];
    }

    /** Suspend them with $save. Whoever listens for a suspension can ask ending(): then they aren't told that they still pay. */
    public function suspending(bool $end, Closure $save): void
    {
        $this->ending = $end;
        try {
            $save();
        } finally {
            $this->ending = false;
        }
    }

    public function ending(): bool
    {
        return $this->ending;
    }

    /** @return list<string> */
    public function end(?User $by, User $member): array
    {
        $ended = $this->end === null ? [] : ($this->end)($member);
        if ($ended !== []) {
            $this->log->record($by, 'member.payments_ended', 'user', $member->id, ['groups' => $ended]);
        }

        return $ended;
    }

    public function link(User $member): ?string
    {
        return $this->link === null ? null : ($this->link)($member);
    }
}
