<?php

namespace Forumwright\Links;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\RateLimiter;

/** Fetches one link preview in the background; at most 30 a minute for the whole site. */
final class FetchLinkPreview implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** A job that got lost doesn't keep its page out of the line for good. */
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $previewId) {}

    public function uniqueId(): string
    {
        return (string) $this->previewId;
    }

    public function handle(LinkPreviews $previews): void
    {
        if (! RateLimiter::attempt('forumwright-link-previews', 30, fn () => true, 60)) {
            $this->release(60);

            return;
        }
        $previews->fetch($this->previewId);
    }
}
