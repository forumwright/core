<?php

namespace Forumwright\Members;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

final class BuildAccountExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Two real tries; the others only look whether the one at work is still alive. */
    public int $tries = 5;

    public int $maxExceptions = 2;

    public int $timeout = 600;

    public function __construct(public readonly int $exportId) {}

    public function handle(AccountExport $exports): void
    {
        if (! $exports->build($this->exportId)) {
            $this->release(AccountExport::GONE / 2);
        }
    }

    public function failed(Throwable $e): void
    {
        DB::table('account_exports')->where('id', $this->exportId)
            ->where(fn ($q) => $q->where('status', 'pending')->orWhere(fn ($q) => $q->where('status', AccountExport::BUILDING)->where('updated_at', '<', now()->subSeconds(AccountExport::GONE))))
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
