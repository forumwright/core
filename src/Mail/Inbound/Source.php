<?php

namespace Forumwright\Mail\Inbound;

/** Somewhere mail waits for us. */
interface Source
{
    /**
     * What's waiting, oldest first.
     *
     * @return iterable<string>
     *
     * @throws CannotCollect
     */
    public function waiting(int $limit): iterable;

    /** @return Arrived|null null when it's gone or too big */
    public function get(string $id): ?Arrived;

    /** We're done with it. Only called once everything about it is saved. */
    public function done(string $id, string $outcome): void;

    /** Not now: it's still waiting the next time we look. */
    public function later(string $id): void;

    public function close(): void;
}
