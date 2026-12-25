<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Forumwright\Pages\Block as PageBlock;
use Forumwright\Pages\BlockRegistry;
use Forumwright\Support\WhenMade;
use Illuminate\Contracts\Foundation\Application;

/**
 * Blocks for the page builder: (new Block)->add(RecipeBlock::class). Each is a class that extends
 * Forumwright\Pages\Block, and its type() starts with the extension's id: "sample-recipes-card". One that doesn't, or
 * that already exists, is reported and left out. While the extension is off its blocks are left out of pages, and come back with it.
 */
final class Block extends BaseExtender
{
    /** @var list<class-string<PageBlock>> */
    private array $classes = [];

    /** @param class-string<PageBlock> ...$classes */
    public function add(string ...$classes): self
    {
        array_push($this->classes, ...array_values($classes));

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        WhenMade::tell($app, BlockRegistry::class, function (BlockRegistry $registry) use ($app, $extension): void {
            foreach ($this->classes as $class) {
                try {
                    $registry->add($app->make($class), $extension->id);
                } catch (\Throwable $e) {
                    report($e); // one broken block, not a broken page
                }
            }
        });
    }
}
