<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Forumwright\View\Icons;
use Forumwright\View\Kit;
use Forumwright\View\Names;
use Forumwright\View\Slots;
use Illuminate\Contracts\Foundation\Application;

/**
 * Views: a namespace for the extension's own Blade files, and components placed in core's named slots
 * (Slots::NAMES). (new View)->namespace('hello', __DIR__.'/views')->slot('profile.after', 'hello::badge', 10)
 */
final class View extends BaseExtender
{
    /** @var array<string, string> */
    private array $namespaces = [];

    /** @var list<array{string, string|\Closure, int}> */
    private array $slots = [];

    /** @var list<array{string, array<string, string>}> */
    private array $icons = [];

    /** @var list<array{\Closure(list<int>): array<int, mixed>, int}> */
    private array $names = [];

    public function namespace(string $name, string $path): self
    {
        if ($name === Kit::PREFIX) {
            throw new \InvalidArgumentException('The name "'.Kit::PREFIX.'" belongs to Forumwright\'s own toolkit. Give your views another one, such as your extension\'s.');
        }
        $this->namespaces[$name] = $path;

        return $this;
    }

    /** @param string|\Closure $view a view name, or a closure returning HTML/Htmlable from the slot's data */
    public function slot(string $slot, string|\Closure $view, int $priority = 0): self
    {
        $this->slots[] = [$slot, $view, $priority];

        return $this;
    }

    /**
     * Something small beside members' names, in discussions, groups and lists of people. One call for everybody on the page:
     *
     * ->besideNames(fn (array $ids): array => Shelf::query()->whereIn('user_id', $ids)->get()
     *     ->mapWithKeys(fn (Shelf $s) => [$s->user_id => view('badges::beside', ['shelf' => $s])])->all())
     *
     * @param  \Closure(list<int>): array<int, mixed>  $ask  members' numbers => a view, an HtmlString or plain text for those who have something
     */
    public function besideNames(\Closure $ask, int $priority = 0): self
    {
        $this->names[] = [$ask, $priority];

        return $this;
    }

    /**
     * Your own icons, beside the toolkit's: ->icons('recipes', ['waffle' => 'M4 4h16v16H4z']) is icon="recipes:waffle".
     *
     * @param  array<string, string>  $icons  name => what an SVG path's "d" holds, drawn on 24 by 24 with lines
     */
    public function icons(string $prefix, array $icons): self
    {
        $this->icons[] = [$prefix, $icons];

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        foreach ($this->namespaces as $name => $path) {
            $app['view']->addNamespace($name, $path);
        }
        foreach ($this->icons as [$prefix, $icons]) {
            Icons::add($prefix, $icons);
        }
        foreach ($this->names as [$ask, $priority]) {
            $app->make(Names::class)->add($ask, $priority, $extension->id);
        }
        foreach ($this->slots as [$slot, $view, $priority]) {
            $app->make(Slots::class)->add($slot, $view, $priority, $extension->id);
        }
    }
}
