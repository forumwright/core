<?php

namespace Forumwright\Extend;

use Closure;
use Forumwright\Extensions\Extension;
use Forumwright\Models\User;
use Forumwright\Support\HeaderNav;
use Illuminate\Contracts\Foundation\Application;

/**
 * A link in the site's main menu, in the header and in the Menu on phones, after Forumwright's own:
 * (new Menu)->link('badges::messages.title', route: 'badges.index', when: fn (?User $reader) => $reader !== null)
 *
 * An owner with a menu of their own puts it where they like. Until then it stands at the end.
 *
 * `when` is asked on every page: answer from a setting or a permission, never with a query. It only hides the link, so
 * protect the page too.
 */
final class Menu extends BaseExtender
{
    /** @var list<array{label: string, route: string, when: (Closure(?User): bool)|null, icon: string|null}> */
    private array $links = [];

    /**
     * @param  string  $label  words, or better a key of your own: it's said in the reader's language
     * @param  string  $route  the name of a route. The link is marked on every page whose route begins the same: badges.index on badges.*
     * @param  (Closure(?User): bool)|null  $when  who sees it. Without it: everybody
     * @param  string|null  $icon  one of the toolkit's, or your own (recipes:pot), for the Menu on phones. Without it: the extension's own, from its extension.json
     */
    public function link(string $label, string $route, ?Closure $when = null, ?string $icon = null): self
    {
        $this->links[] = ['label' => $label, 'route' => $route, 'when' => $when, 'icon' => $icon];

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        foreach ($this->links as $link) {
            HeaderNav::add(['icon' => $link['icon'] ?? $extension->icon, 'owner' => $extension->id] + $link); // the icon the menu builder shows, too
        }
    }
}
