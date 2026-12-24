<?php

namespace Forumwright\Privacy;

use Forumwright\Extensions\Remembered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The rest of an erase, after the account itself is empty: its files, its posts' words, other servers. Each is tried
 * until it's done, so a full disk, a restart or a server that's down never leaves half of someone behind.
 */
final class Erasures
{
    public function __construct(private readonly PersonalData $data, private readonly Remembered $remembered) {}

    /** Does what fits in the given seconds; true when nothing is left. */
    public function work(int $id, float $seconds): bool
    {
        $row = DB::table('erasures')->where('id', $id)->first();
        if ($row === null || $row->next_at === null) {
            return true;
        }
        // One at a time: whoever moves the clock does the work, and if they're cut off it comes round again. A clock that's ahead: someone has it.
        if ($row->next_at > now()->toDateTimeString() || DB::table('erasures')->where('id', $id)->where('next_at', $row->next_at)->update(['next_at' => now()->addMinutes(10), 'tries' => $row->tries + 1]) !== 1) {
            return false;
        }
        $until = microtime(true) + $seconds;
        if (str_contains((string) $row->steps, Remembered::STEP)) {
            $this->remembered->catchUp($id);
            $row = DB::table('erasures')->where('id', $id)->first() ?? $row;
            $row->tries--; // this go is ours already
        }
        $files = $this->deleteFiles((array) json_decode((string) $row->files, true));
        $steps = [];
        $more = false; // stopped by the clock, not by something to wait for
        foreach ((array) json_decode((string) $row->steps, true) as $name) {
            $do = $this->data->laterSteps()[$name] ?? null;
            try {
                if ($do === null || ! $do((int) $row->user_id, $until)) { // an extension that's off now: when it's back
                    $steps[] = $name;
                    $more = $more || microtime(true) >= $until;
                }
            } catch (Throwable $e) {
                report($e);
                $steps[] = $name;
            }
        }
        $done = $files === [] && $steps === [];
        // The first go is the page's own and short: the next is due at once.
        // Not when it took so long that someone else has it by now: what's left is theirs to say.
        $mine = DB::table('erasures')->where('id', $id)->where('tries', $row->tries + 1)->update([
            'files' => $files === [] ? null : json_encode($files), 'steps' => $steps === [] ? null : json_encode($steps),
            'next_at' => $done ? null : ($more || (int) $row->tries === 0 ? now() : now()->addMinutes(min(1440, 5 * 2 ** min(9, (int) $row->tries)))),
            'finished_at' => $done ? now() : null,
        ]);

        return $done && $mine === 1;
    }

    /** The ones whose turn it is. One small look at an index when there are none. */
    public function due(): void
    {
        foreach (DB::table('erasures')->where('next_at', '<=', now())->orderBy('next_at')->limit(20)->pluck('id') as $id) {
            FinishErase::dispatch((int) $id);
        }
    }

    public function isDue(int $id): bool
    {
        return DB::table('erasures')->where('id', $id)->where('next_at', '<=', now())->exists();
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $files
     * @return list<array{string, string}> what couldn't be deleted
     */
    private function deleteFiles(array $files): array
    {
        $left = [];
        foreach ($files as [$disk, $path]) {
            try {
                $gone = Storage::disk($disk)->delete($path) || ! Storage::disk($disk)->exists($path);
            } catch (Throwable $e) {
                report($e);
                $gone = false;
            }
            if (! $gone) {
                $left[] = [$disk, $path];
            }
        }

        return $left;
    }
}
