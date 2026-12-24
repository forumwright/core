<?php

namespace Forumwright\Mail\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;

/** Amazon asks us to open a link before it sends reports. Only ever Amazon's own address. */
final class ConfirmSesTopic implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $url) {}

    public function handle(): void
    {
        $p = parse_url($this->url);
        if (! is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['port']) || isset($p['user']) || ! preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', (string) ($p['host'] ?? ''))) {
            return;
        }
        Http::timeout(15)->withoutRedirecting()->get($this->url)->throw();
    }
}
