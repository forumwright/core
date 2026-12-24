<?php

namespace Forumwright\Pages;

use Forumwright\Settings\Settings;
use Illuminate\Contracts\Foundation\Application;

/**
 * Part of the name every kept drawing has: a new value, and none of them is used again. However many posts a request
 * or a job hides, it's written once, after the last one; a long job writes it every ten seconds as well.
 */
final class Epoch
{
    private const KEY = 'pages.epoch';

    private const EVERY = 10;

    /** When the first change came that isn't written yet. */
    private ?int $since = null;

    private bool $waiting = false;

    public function __construct(private readonly Application $app) {}

    public function changed(): void
    {
        if (($this->settings()->get(Pages::INDEX) ?? []) === []) {
            return; // no built pages
        }
        $this->since ??= now()->getTimestamp();
        if (now()->getTimestamp() - $this->since >= self::EVERY) {
            $this->write();
        } elseif (! $this->waiting) {
            $this->waiting = true; // one at a time, however long the process lives; jobs end with an event (the provider)
            $this->app->terminating(function (): void {
                $this->waiting = false;
                $this->write();
            });
        }
    }

    public function now(): string
    {
        $this->write();

        return (string) $this->settings()->get(self::KEY, '0');
    }

    public function write(): void
    {
        if ($this->since !== null) {
            $this->since = null;
            $this->settings()->set(self::KEY, bin2hex(random_bytes(5)));
        }
    }

    private function settings(): Settings
    {
        return $this->app->make(Settings::class);
    }
}
