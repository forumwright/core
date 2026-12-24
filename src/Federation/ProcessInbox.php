<?php

namespace Forumwright\Federation;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** An inbox POST, handled in the background (answered 202 at once), checked against the time it arrived. */
final class ProcessInbox implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /**
     * @param  array<string, string>  $headers
     * @param  array{0: string, 1: int}|null  $owner
     */
    public function __construct(
        public readonly string $method, public readonly string $target, public readonly array $headers,
        public readonly string $body, public readonly ?array $owner, public readonly int $receivedAt, public readonly ?string $digest = null,
    ) {}

    public function handle(Inbox $inbox): void
    {
        $inbox->process($this->method, $this->target, $this->headers, $this->body, $this->owner, $this->receivedAt, $this->digest ?? null);
    }
}
