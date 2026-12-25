<?php

namespace Forumwright\Console;

use Forumwright\Mail\Owed;
use Illuminate\Console\Command;

final class SendOwed extends Command
{
    protected $signature = 'forumwright:mail-owed';

    protected $description = 'Send the emails about accounts that the mail server wouldn’t take before';

    public function handle(Owed $owed): int
    {
        if (($sent = $owed->run()) > 0) {
            $this->info("{$sent} sent.");
        }

        return self::SUCCESS;
    }
}
