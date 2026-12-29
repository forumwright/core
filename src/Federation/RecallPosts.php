<?php

namespace Forumwright\Federation;

use Forumwright\Door\Door;
use Forumwright\Networks\Networks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Takes posts and replies back from other servers, and the community's own from Bluesky, once a guest can't read
 * them here any more: the author stopped sharing or was suspended, the group went private, the tag was restricted.
 * Asked for by whatever changed (many changes at once make one run), and every hour for anything else. A lot to take
 * back goes in batches, each run asking for the next.
 */
final class RecallPosts implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    /** False: only what is waiting to be taken back from Bluesky, without looking through everything first. */
    public bool $look = true;

    public function __construct(bool $look = true)
    {
        $this->look = $look;
    }

    public function uniqueId(): string
    {
        return $this->look ? '' : 'answers';
    }

    public static function soon(): void
    {
        app(Networks::class)->recheck();
        if (DB::table('fed_notes')->exists() || DB::table('fed_bluesky_posts')->where('own', true)->exists() || DB::table('fed_bluesky_answers')->exists()) {
            self::dispatch()->afterCommit();
        }
    }

    public function handle(Publisher $publisher, BlueskyAnswers $answers, Fed $fed, Door $door): void
    {
        $door->aboutCopies(fn () => $this->recall($publisher, $answers, $fed));
    }

    private function recall(Publisher $publisher, BlueskyAnswers $answers, Fed $fed): void
    {
        if ($fed->enabled() && ($wait = $this->look ? $answers->recall() : $answers->askToDelete()) !== null) {
            self::dispatch(false)->delay(now()->addSeconds($wait));
        }
        if (! $this->look) {
            return;
        }
        $publisher->recall();
        if (($wait = $publisher->takeBack()) !== null) {
            self::dispatch()->delay(now()->addSeconds($wait));
        }
    }
}
