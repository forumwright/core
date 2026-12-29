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
    /** @var list<array{label: ?Closure, start: ?Closure, warn: ?Closure, left: ?Closure, payer: ?Closure, deleting: ?Closure, payers: ?Closure, sells: ?Closure}> */
    private array $gates = [];

    /**
     * @param  (Closure(Group, string=): ?string)|null  $label  the Join button's words, or null for the usual ones; also gets the page's ?code=
     * @param  (Closure(User, Group, string=): ?string)|null  $start  a page to send the member to instead of joining, or null
     * @param  (Closure(Group, ?User=): ?string)|null  $warn  what the Leave confirmation says to this member, or null for the usual words
     * @param  (Closure(User, Group, bool=): mixed)|null  $left  called once a member is out: they left, or (true) whoever runs the group removed them; true when it told them
     * @param  (Closure(User, Group, bool): ?string)|null  $payer  for whoever is about to remove this member: that they pay, and what happens to it. True: this person manages the group, and may read how much
     * @param  (Closure(Group): mixed)|null  $deleting  the group is about to be deleted, in the same transaction
     * @param  (Closure(Group): array{running: int, paying: int})|null  $payers  how many pay for it, for whoever is about to delete it
     * @param  (Closure(Group, ?User): list<array{title: ?string, url: ?string}>)|null  $sells  what's for sale and gives this group, or was bought and still runs: it can't be deleted while there is any. Null for the title and the address where this person may not see it
     */
    public function add(?Closure $label = null, ?Closure $start = null, ?Closure $warn = null, ?Closure $left = null, ?Closure $payer = null, ?Closure $deleting = null, ?Closure $payers = null, ?Closure $sells = null): void
    {
        $this->gates[] = compact('label', 'start', 'warn', 'left', 'payer', 'deleting', 'payers', 'sells');
    }

    /** First thing in the transaction that takes a group off the site: its members and its name are still there. */
    public function deleting(Group $group): void
    {
        foreach ($this->gates as $g) {
            $g['deleting'] && ($g['deleting'])($group);
        }
    }

    /** @return list<array{title: ?string, url: ?string}> what's sold and gives this group, by name only to who may see it */
    public function sells(Group $group, ?User $viewer): array
    {
        return array_merge([], ...array_map(fn (array $g): array => $g['sells'] ? array_values(($g['sells'])($group, $viewer)) : [], $this->gates));
    }

    /** @return array{running: int, paying: int} how many are charged again and again, and how many paid and still have it (those among them) */
    public function payers(Group $group): array
    {
        $n = ['running' => 0, 'paying' => 0];
        foreach ($this->gates as $g) {
            $some = $g['payers'] ? ($g['payers'])($group) : [];
            $n = ['running' => $n['running'] + (int) ($some['running'] ?? 0), 'paying' => $n['paying'] + (int) ($some['paying'] ?? 0)];
        }

        return $n;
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
