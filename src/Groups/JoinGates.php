<?php

namespace Forumwright\Groups;

use Closure;
use Forumwright\Models\Group;
use Forumwright\Models\User;

/**
 * Hooks into joining and leaving a group, for extensions and Pro (paid groups): a different Join label, a page to
 * send the member to instead of joining at once (a checkout), a warning when leaving, what removing them means for
 * their money, and a call once they're out.
 */
final class JoinGates
{
    /** @var list<array{label: ?Closure, start: ?Closure, warn: ?Closure, left: ?Closure, payer: ?Closure}> */
    private array $gates = [];

    /**
     * @param  (Closure(Group, string=): ?string)|null  $label  the Join button's words, or null for the usual ones; also gets the page's ?code=
     * @param  (Closure(User, Group, string=): ?string)|null  $start  a page to send the member to instead of joining, or null
     * @param  (Closure(Group, ?User=): ?string)|null  $warn  what the Leave confirmation says to this member, or null for the usual words
     * @param  (Closure(User, Group, bool=): mixed)|null  $left  called once a member is out: they left, or (true) whoever runs the group removed them; true when it told them
     * @param  (Closure(User, Group, bool): ?string)|null  $payer  for whoever is about to remove this member: that they pay, and what happens to it. True: this person manages the group, and may read how much
     */
    public function add(?Closure $label = null, ?Closure $start = null, ?Closure $warn = null, ?Closure $left = null, ?Closure $payer = null): void
    {
        $this->gates[] = compact('label', 'start', 'warn', 'left', 'payer');
    }

    public function label(Group $group, string $code = ''): ?string
    {
        return $this->first('label', $group, $code);
    }

    public function start(User $user, Group $group, string $code = ''): ?string
    {
        return $this->first('start', $user, $group, $code);
    }

    public function warn(Group $group, ?User $user = null): ?string
    {
        return $this->first('warn', $group, $user);
    }

    public function payer(User $member, Group $group, bool $manages): ?string
    {
        return $this->first('payer', $member, $group, $manages);
    }

    /** Whether one of them has told the member already: then nobody says it twice. */
    public function left(User $user, Group $group, bool $removed = false): bool
    {
        $told = false;
        foreach ($this->gates as $g) {
            if ($g['left']) {
                $told = ($g['left'])($user, $group, $removed) === true || $told;
            }
        }

        return $told;
    }

    private function first(string $hook, mixed ...$args): ?string
    {
        foreach ($this->gates as $g) {
            if ($g[$hook] && ($v = ($g[$hook])(...$args)) !== null) {
                return (string) $v;
            }
        }

        return null;
    }
}
