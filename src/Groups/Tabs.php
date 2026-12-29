<?php

namespace Forumwright\Groups;

use Closure;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\View\Slots;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/** The tabs extensions add to a group's page (Extend\Group). Without such an extension nothing is asked. */
final class Tabs
{
    /** The group's own. */
    public const OWN = ['posts', 'members', 'about', 'manage'];

    /** @var array<string, array{key: string, label: string, view: string, help: ?string, count: (Closure(Group, ?User): ?int)|null, when: (Closure(Group, ?User): bool)|null, owner: string}> */
    private array $added = [];

    public function __construct(private readonly Slots $slots) {}

    /** @param array{key: string, label: string, view: string, help: ?string, count: (Closure(Group, ?User): ?int)|null, when: (Closure(Group, ?User): bool)|null} $tab */
    public function add(array $tab, string $owner): void
    {
        $key = $tab['key'];
        if (preg_match('/^[a-z][a-z0-9-]{0,29}$/D', $key) !== 1 || in_array($key, self::OWN, true)) {
            throw new InvalidArgumentException("A group's tab can't be called \"{$key}\": it takes small letters, digits and dashes, and not one of the group's own (".implode(', ', self::OWN).').');
        }
        if (isset($this->added[$key])) {
            Log::warning("{$owner} wants a tab \"{$key}\" on groups, and {$this->added[$key]['owner']} has that one already. It's left out.");

            return;
        }
        $this->added[$key] = $tab + ['owner' => $owner];
        $this->slots->add(self::place($key), $tab['view'], owner: $owner);
    }

    /**
     * Those this reader sees on this group. Only ask for somebody who may see the group.
     *
     * @return array<string, array{label: string, help: ?string, count: ?int}>
     */
    public function for(Group $group, ?User $reader): array
    {
        $out = [];
        foreach ($this->added as $key => $tab) {
            if ($tab['when'] !== null && ! $this->ask($key, fn (): bool => ($tab['when'])($group, $reader))) {
                continue;
            }
            $count = $tab['count'] === null ? null : $this->ask($key, fn (): ?int => ($tab['count'])($group, $reader));
            $out[$key] = ['label' => __($tab['label']), 'help' => $tab['help'] === null ? null : __($tab['help'], ['group' => $group->name]), 'count' => $count > 0 ? $count : null];
        }

        return $out;
    }

    /** What stands on the tab. Empty when its view failed, which the log says then. An abort(404) in it is the page's answer. */
    public function draw(string $key, Group $group, ?User $reader): Htmlable
    {
        return $this->slots->render(self::place($key), ['group' => $group, 'reader' => $reader], whole: true);
    }

    private static function place(string $key): string
    {
        return 'group.tab::'.$key;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $what
     * @return T|null
     */
    private function ask(string $key, Closure $what): mixed
    {
        try {
            return $what();
        } catch (Throwable $e) {
            Log::error("The tab \"{$key}\" of {$this->added[$key]['owner']} on a group failed: ".$e->getMessage(), ['exception' => $e]);

            return null;
        }
    }
}
