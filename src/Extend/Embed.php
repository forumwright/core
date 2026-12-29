<?php

namespace Forumwright\Extend;

use Forumwright\Embeds\Place;
use Forumwright\Embeds\Places;
use Forumwright\Extensions\Extension;
use Forumwright\Support\WhenMade;
use Illuminate\Contracts\Foundation\Application;

/**
 * Links to your own pages open up in posts, as links to discussions and groups do: (new Embed)->place(EventPlace::class). The
 * class says which addresses are yours, which of them this reader may open, and what draws them (Forumwright\Embeds\Place).
 */
final class Embed extends BaseExtender
{
    /** @var list<class-string<Place>> */
    private array $places = [];

    /** @param class-string<Place> ...$classes */
    public function place(string ...$classes): self
    {
        array_push($this->places, ...array_values($classes));

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        WhenMade::tell($app, Places::class, function (Places $places) use ($extension): void {
            foreach ($this->places as $class) {
                try {
                    $places->add($class, $extension->id);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }
}
