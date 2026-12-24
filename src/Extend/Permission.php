<?php

namespace Forumwright\Extend;

use Forumwright\Access\PermissionRegistry;
use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;

/**
 * An extension's permissions, as sentences:
 * (new Permission)->add('polls.create', 'Start polls', 'Shown as an option when writing a thread.', section: 'Taking part', perPlace: true)
 * They appear in Roles and permissions and the access checker; check them with Gate / @can like core's.
 * New permissions start "Not set" for every role, so nothing is allowed until an owner says so.
 */
final class Permission extends BaseExtender
{
    /** @var list<array{string, string, string, string, bool}> */
    private array $items = [];

    public function add(string $key, string $label, string $help = '', string $section = 'Taking part', bool $perPlace = false): self
    {
        $this->items[] = [$key, $label, $help, $section, $perPlace];

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        $registry = $app->make(PermissionRegistry::class);
        foreach ($this->items as [$key, $label, $help, $section, $scoped]) {
            $registry->add($key, $label, $help, $section, $scoped, $extension->id);
        }
    }
}
