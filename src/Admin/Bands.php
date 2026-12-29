<?php

namespace Forumwright\Admin;

use Filament\Pages\Dashboard;
use Filament\Pages\Page;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Forumwright\Extensions\Extension;
use Forumwright\Extensions\ExtensionManager;
use Forumwright\View\Icons;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use Throwable;

use function Livewire\on;

/**
 * Every admin page begins with a band (Hero). A page draws it in its view or says it with HasHero; an extension's page that does
 * neither gets a plain one, so nobody has to remember it. Never two: Blade draws what's inside a page before the page around it, so
 * by the time a band is due we know whether there was one.
 */
final class Bands
{
    /** In a page's memo: its band is in a part of the page that isn't drawn again with it. */
    private const IN_A_PART = 'fw_band';

    private bool $drawn = false;

    /** It was drawn by a component inside the page. */
    private bool $byPart = false;

    /** @var array<string, true> pages, by their Livewire id */
    private array $inPart = [];

    public function __construct(private readonly Application $app) {}

    public function listen(): void
    {
        FilamentView::registerRenderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, fn (): string => $this->top());
        on('render', function (Component $page): void {
            if ($page instanceof Page) {
                $this->drawn = $this->byPart = false;
            }
        });
        on('hydrate', function (Component $page, array $memo): void {
            if (isset($memo[self::IN_A_PART])) {
                $this->inPart[$page->getId()] = true;
            }
        });
        on('dehydrate', function (Component $page, ComponentContext $context): void {
            if (isset($this->inPart[$page->getId()])) {
                $context->addMemo(self::IN_A_PART, true);
            }
        });
    }

    /** The band's view says so whenever it's drawn. */
    public function drawn(): void
    {
        $this->drawn = true;
        $by = Livewire::current();
        if ($by instanceof Component && ! $by instanceof Page) {
            $this->byPart = true;
        }
    }

    /** What stands first in the page that is being drawn, when it hasn't drawn a band of its own. */
    private function top(): string
    {
        $page = Livewire::current();
        if (! $page instanceof Page || $page instanceof Dashboard) {
            return '';
        }
        [$drawn, $byPart] = [$this->drawn, $this->byPart];
        $this->drawn = $this->byPart = false;
        if ($byPart) {
            $this->inPart[$page->getId()] = true;
        }
        if ($drawn || isset($this->inPart[$page->getId()])) {
            return '';
        }
        $extension = $this->of($page);
        try {
            if (method_exists($page, 'band')) {
                return view('forumwright::admin.list-hero', $page->band())->render();
            }
        } catch (Throwable $e) {
            if ($extension === null) {
                throw $e;
            }
            Log::error("{$extension->name}: the band on ".$page::class.' couldn’t be drawn, so it gets the plain one. '.$e->getMessage(), ['exception' => $e]);
        }
        if ($extension === null) {
            return '';
        }
        try {
            return view('forumwright::admin.list-hero', ['hero' => self::plain($extension, $page), 'action' => null])->render();
        } catch (Throwable $e) {
            Log::error("{$extension->name}: ".$page::class.' has no band, and the plain one couldn’t be drawn either. '.$e->getMessage(), ['exception' => $e]);

            return '';
        } finally {
            $this->drawn = false;
        }
    }

    /** The extension's own icon, color, name and line. The page's heading stands above it already, so it isn't said twice. */
    private static function plain(Extension $extension, Page $page): Hero
    {
        $heading = trim(strip_tags((string) $page->getHeading()));
        $line = trim($extension->description);
        [$title, $line] = strcasecmp($heading, $extension->name) !== 0
            ? [$extension->name, $line !== '' ? $line : 'Version '.$extension->version]
            : [$line !== '' ? $line : 'The extension '.$extension->name, 'Version '.$extension->version];

        return new Hero(area: 'idle', icon: Icons::svg($extension->icon, 28), title: $title, line: $line, tint: $extension->color);
    }

    private function of(Page $page): ?Extension
    {
        $from = $this->app->make(AdminRegistry::class)->extensions;
        foreach ($page->getRenderHookScopes() as $class) {
            if (isset($from[$class])) {
                return $this->app->make(ExtensionManager::class)->all()[$from[$class]] ?? null;
            }
        }

        return null;
    }
}
