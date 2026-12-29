<?php

namespace Forumwright\Console;

use Forumwright\View\LookCheck;
use Illuminate\Console\Command;

/** For people who build extensions, by hand and in their CI: does it follow every community's look? */
final class CheckLook extends Command
{
    protected $signature = 'forumwright:check-look {path : The extension\'s folder}';

    protected $description = 'Find what would make an extension look out of place: fixed colors, left and right, unknown toolkit parts, admin pages without a band, pictures and buttons without a name';

    public function handle(LookCheck $check): int
    {
        $path = (string) $this->argument('path');
        if (! is_dir($path)) {
            $this->components->error("There is no folder {$path}.");

            return self::INVALID;
        }
        $found = $check->folder($path);
        foreach ($found as $f) {
            $this->line("{$f['file']}:{$f['line']}  {$f['say']}");
        }
        $found === [] ? $this->components->info('It follows the look.') : $this->components->error(count($found).' to fix. Where a line is right as it is, say why in a comment on it or just above it: "look: …".');

        return $found === [] ? self::SUCCESS : self::FAILURE;
    }
}
