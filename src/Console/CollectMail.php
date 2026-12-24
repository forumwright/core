<?php

namespace Forumwright\Console;

use Forumwright\Mail\Inbound\Collector;
use Illuminate\Console\Command;

/** Every minute: look for replies that came by email. Does nothing until an admin sets it up. */
final class CollectMail extends Command
{
    protected $signature = 'forumwright:mail-in';

    protected $description = 'Collect replies that came by email';

    public function handle(Collector $collector): int
    {
        $n = $collector->run();
        if ($n > 0) {
            $this->info("Handled {$n}.");
        }

        return self::SUCCESS;
    }
}
