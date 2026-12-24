<?php

namespace Forumwright\Console;

use Forumwright\Privacy\Unanswered;
use Illuminate\Console\Command;

/** For extension authors: does everything stored about members have an answer for when an account is erased? */
final class CheckPersonalData extends Command
{
    protected $signature = 'forumwright:personal-data';

    protected $description = 'Name any table or column about a member that erasing an account would leave behind';

    public function handle(Unanswered $unanswered): int
    {
        $missing = $unanswered->list();
        foreach ($missing as $line) {
            $this->error($line);
        }
        if ($missing === []) {
            $this->info('Every table and column about a member has an answer.');
        }

        return $missing === [] ? self::SUCCESS : self::FAILURE;
    }
}
