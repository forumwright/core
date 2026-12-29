<?php

namespace Forumwright\Admin;

use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Forumwright\Admin\Pages\Appearance;
use Forumwright\Admin\Pages\Extensions;
use Forumwright\Admin\Pages\WhoGetsIn;
use Forumwright\Extensions\ExtensionManager;
use Forumwright\Extensions\Watch;
use Throwable;

use function Filament\Support\original_request;

/**
 * The admin's side menu, without what extensions bring: with ten of them it would be a list of strangers between our own places. Theirs
 * are one press away on the Extensions page. Who can't open that page keeps them here.
 */
final class Navigation extends NavigationManager
{
    /** @var array<class-string, NavigationItem> what this person may open, in the order the extensions named them */
    private array $theirs = [];

    public function mountNavigation(): void
    {
        parent::mountNavigation();
        $from = app(AdminRegistry::class)->extensions;
        if ($from === []) {
            return;
        }
        $ours = array_diff([...$this->panel->getPages(), ...$this->panel->getResources()], array_keys($from));
        $menu = [];
        foreach ($this->navigationItems as $item) {
            $of = $item->getKey(); // the class it came from
            if (isset($from[$of])) {
                $this->theirs[$of] = $item;
            }
            in_array($of, $ours, true) ? $menu[$of] = $item : null;
        }
        if (! Extensions::canAccess()) {
            return;
        }
        $this->navigationItems = array_values($menu);
        if (! isset($menu[Extensions::class])) {
            return;
        }
        $menu[Extensions::class]->activeWhen(fn (): bool => original_request()->routeIs(Extensions::getNavigationItemActiveRoutePattern()) || original_request()->routeIs(...$this->routes(array_keys($from))));
        $waiting = [];
        foreach ($this->numbers() as $id => $n) {
            $waiting[] = number_format($n).' in '.(app(ExtensionManager::class)->all()[$id]->name ?? $id);
        }
        if ($waiting !== [] && app(Watch::class)->found()['risks'] === []) { // a red number is only ever about security
            $menu[Extensions::class]->badge(number_format(count(app(Watch::class)->found()['newer']) + array_sum($this->numbers())), 'warning')
                ->badgeTooltip(implode(', ', array_filter([Extensions::getNavigationBadgeTooltip(), ...$waiting])));
        }
    }

    /** @return list<array{class: class-string, label: string, url: string, badge: ?string, tip: ?string}> the pages of an extension with a place in a menu */
    public function of(string $extension): array
    {
        $out = [];
        foreach ($this->theirs() as $class => $item) {
            if (app(AdminRegistry::class)->extensions[$class] === $extension && $item->isVisible() && filled($url = $item->getUrl())) {
                $out[] = ['class' => $class, 'label' => strip_tags((string) $item->getLabel()), 'url' => $url, 'badge' => $item->getBadge(), 'tip' => ($tip = $item->getBadgeTooltip()) === null ? null : strip_tags((string) $tip)];
            }
        }

        return $out;
    }

    /** Where an extension's settings are: the first place it named, one with a menu item before others. Null when this person may open none. */
    public function settings(string $extension): ?string
    {
        if (($its = $this->of($extension)) !== []) {
            return $its[0]['url'];
        }
        foreach (array_keys(app(AdminRegistry::class)->extensions, $extension, true) as $class) {
            if ((is_subclass_of($class, Page::class) || (is_subclass_of($class, Resource::class) && $class::hasPage('index'))) && $class::canAccess()) {
                return $class::getUrl();
            }
        }

        return null;
    }

    /** @return list<array{label: string, url: string, of: ?string, words: string}> everything this person has in the menu or on the Extensions page, for the search */
    public function places(): array
    {
        $this->theirs();
        $from = app(AdminRegistry::class)->extensions;
        $out = [];
        foreach (array_unique($from) as $id) {
            $name = app(ExtensionManager::class)->all()[$id]->name ?? $id;
            try {
                foreach ($this->of($id) as $its) {
                    $out[$its['url']] = ['label' => $its['label'], 'url' => $its['url'], 'of' => $name, 'words' => $its['label'].' '.$name];
                }
                if (($first = $this->settings($id)) !== null) { // by its own name, whatever its page is called
                    $out[$first] = ['label' => $name.' settings', 'url' => $first, 'of' => $name, 'words' => $name.' settings '.($out[$first]['label'] ?? '')];
                }
            } catch (Throwable $e) {
                report($e); // one that's broken, not the search
            }
        }
        foreach ($this->navigationItems as $item) {
            if (! isset($from[$item->getKey()]) && $item->isVisible() && filled($url = $item->getUrl())) {
                $label = strip_tags((string) $item->getLabel());
                $out[$url] = ['label' => $label, 'url' => $url, 'of' => null, 'words' => $label];
            }
        }
        // Appearance has tabs that aren't in the side menu: "menu" finds the menu builder.
        foreach (Appearance::canAccess() ? Appearance::tabStrip(Appearance::class) : [] as $tab) {
            $out[$tab['url']] ??= ['label' => 'Appearance: '.$tab['label'], 'url' => $tab['url'], 'of' => null, 'words' => $tab['label'].' Appearance'];
        }

        if (WhoGetsIn::canAccess()) { // the switch stands on a page named after something else
            $out[WhoGetsIn::getUrl().'#fwg-pk'] = ['label' => 'Who gets in: Passkeys', 'url' => WhoGetsIn::getUrl().'#fwg-pk', 'of' => null, 'words' => 'Passkeys two-factor'];
        }

        return array_values($out);
    }

    /** @return array<class-string, NavigationItem> */
    private function theirs(): array
    {
        if (! $this->isNavigationMounted) {
            $this->panel->getNavigation(); // the panel's own way, so the items arrive here
        }

        return $this->theirs;
    }

    /** @return array<string, int> extension => what waits in it */
    private function numbers(): array
    {
        $out = [];
        foreach ($this->theirs as $class => $item) {
            $id = app(AdminRegistry::class)->extensions[$class];
            $n = (int) preg_replace('/\D/', '', preg_match('/^[\d.,\s]+\+?$/', (string) $item->getBadge()) ? (string) $item->getBadge() : '');
            if ($n > 0) {
                $out[$id] = ($out[$id] ?? 0) + $n;
            }
        }

        return $out;
    }

    /**
     * @param  list<class-string>  $classes
     * @return list<string>
     */
    private function routes(array $classes): array
    {
        return array_map(fn (string $class): string => method_exists($class, 'getRouteBaseName') ? $class::getRouteBaseName().'.*' : $class::getRouteName(), $classes);
    }
}
