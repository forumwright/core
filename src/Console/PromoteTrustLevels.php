<?php

namespace Forumwright\Console;

use Forumwright\Access\TrustLevels;
use Illuminate\Console\Command;

final class PromoteTrustLevels extends Command
{
    protected $signature = 'forumwright:trust-levels';

    protected $description = 'Move members who have earned it up to the next trust level';

    public function handle(TrustLevels $trust): int
    {
        $this->info($trust->promoteDue().' members moved up.');

        return self::SUCCESS;
    }
}
