<?php

namespace Forumwright\Extend;

use Closure;
use Forumwright\Extensions\Extension;
use Forumwright\Groups\Tabs;
use Forumwright\Models\Group as GroupModel;
use Forumwright\Models\User;
use Illuminate\Contracts\Foundation\Application;

/**
 * A tab of your own on every group's page, right after Posts:
 *
 * (new Group)->tab('events', label: 'calendar::messages.events', view: 'calendar::group', help: 'calendar::messages.events_help',
 *     count: fn (Group $group, ?User $reader): ?int => …, when: fn (Group $group, ?User $reader): bool => …)
 *
 * Its address is $group->url().'?tab=events', and that stays. Your view is drawn there with the whole width under the group's head,
 * and gets $group and $reader. When you list a group's people, ask for state "active": members() also has those who only asked to
 * join. Nothing of it is asked or shown for somebody who may not see the group, and nothing hints at it.
 *
 * When a group is deleted, Group::query() finds it no longer, from that moment on: so ask it before you name one, in the lines of a
 * notification, say, and leave out what isn't there. Its row goes some minutes later. What you keep about groups goes with it if your
 * table has a foreign key to groups that cascades; files you delete when Group::deleted tells you.
 */
final class Group extends BaseExtender
{
    /** @var list<array{key: string, label: string, view: string, help: ?string, count: (Closure(GroupModel, ?User): ?int)|null, when: (Closure(GroupModel, ?User): bool)|null}> */
    private array $tabs = [];

    /**
     * @param  string  $key  small letters, digits and dashes. When two extensions want the same one, whoever was turned on first keeps it
     * @param  string  $label  a key of your own: it's said in the reader's language
     * @param  string  $view  the name of a view. What it pushes to the page's head arrives there, on this tab only
     * @param  string|null  $help  one line under the tabs, a key of your own. :group is the group's name
     * @param  (Closure(GroupModel, ?User): ?int)|null  $count  a number beside the word. Asked on every page of the group, so one quick query at most; null and 0 show none
     * @param  (Closure(GroupModel, ?User): bool)|null  $when  who sees it, of those who may see the group. Without it: all of them
     */
    public function tab(string $key, string $label, string $view, ?string $help = null, ?Closure $count = null, ?Closure $when = null): self
    {
        $this->tabs[] = ['key' => $key, 'label' => $label, 'view' => $view, 'help' => $help, 'count' => $count, 'when' => $when];

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        foreach ($this->tabs as $tab) {
            $app->make(Tabs::class)->add($tab, $extension->id);
        }
    }
}
