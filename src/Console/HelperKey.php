<?php

namespace Forumwright\Console;

use Forumwright\Access\AuditLog;
use Forumwright\Helper\Client;
use Forumwright\Helper\Companies;
use Forumwright\Helper\Setup;
use Forumwright\Helper\Stopped;
use Forumwright\Helper\Trouble;
use Illuminate\Console\Command;

/**
 * Gives the AI helper its key from the server's console: typed unseen, or piped in. One small call tries it, and only a
 * key that works is saved, encrypted. The key is never an argument, so it isn't in the shell's history or the process list.
 */
class HelperKey extends Command
{
    protected $signature = 'forumwright:helper-key {--company=anthropic : Whose key it is}';

    protected $description = 'Try a key for the AI helper, and save it when it works';

    public function handle(Setup $setup, Client $client, AuditLog $audit): int
    {
        $company = (string) $this->option('company');
        if (! isset(Companies::ALL[$company])) {
            $this->error('We don’t know that company. Use one of: '.implode(', ', array_keys(Companies::ALL)).'.');

            return self::FAILURE;
        }
        $key = trim($this->read());
        if ($key === '') {
            $this->error('No key came in. Nothing was changed.');

            return self::FAILURE;
        }
        try {
            $client->test($company, $key);
        } catch (Stopped) {
            $this->error('A limit on calls or spending is reached, so the key wasn’t tried. Nothing was changed.');

            return self::FAILURE;
        } catch (Trouble $e) {
            $this->error('The key wasn’t saved. '.$e->getMessage());

            return self::FAILURE;
        }
        $setup->saveKey($key);
        $setup->save(['company' => $company] + (Companies::knows($company, $setup->model()) ? [] : ['model' => Companies::ALL[$company]['pick']]));
        $client->fine();
        $audit->record(null, 'helper.key_new', details: ['company' => $company, 'via' => 'console']);
        $this->info('The key works and is saved.');

        return self::SUCCESS;
    }

    /** Its own method, so a test can hand one in. */
    protected function read(): string
    {
        return stream_isatty(STDIN) ? (string) $this->secret('Key (it stays hidden)') : (string) stream_get_contents(STDIN);
    }
}
