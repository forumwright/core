<?php

namespace Forumwright\Extensions;

use Forumwright\Update\Updates;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;
use Throwable;

/** Whether this server can install extensions, really tried. Each line: how it is (ok, note or bad), what, and what to do. */
final class Health
{
    /** @return list<array{0: 'ok'|'note'|'bad', 1: string, 2: string}> */
    public function look(): array
    {
        $out = [];
        $writes = $this->canWrite();
        $out[] = $writes ? ['ok', 'The extensions folder can be written to', 'No command line needed.']
            : ['bad', 'The extensions folder can’t be written to', Updates::kind() === 'docker' ? 'In the folder with your compose.yaml, run “docker compose exec -u root app chown www-data '.storage_path().'”, then “docker compose restart”.' : 'Ask your host to let PHP write to '.Sets::root().'.'];
        foreach (['Packagist' => config('forumwright.catalog_packages_url').'/packages.json', 'GitHub' => 'https://api.github.com/zen'] as $who => $url) {
            $out[] = $this->answers($url) ? ['ok', $who.' answers', $who === 'GitHub' ? 'Most extensions are downloaded from there.' : 'That’s where the list of extensions is. Once a day this site asks there about new versions and security problems in the extensions you have, by their names. Names from your other sources are never sent.']
                : ['bad', $who.' doesn’t answer', 'Ask your host to allow outgoing connections to '.parse_url($url, PHP_URL_HOST).'.'];
        }
        $free = Disk::free();
        $out[] = match (true) {
            $free === null => ['note', 'The free space can’t be measured', 'Your host hides it. If the disk is full, a change stops and is put back.'],
            $free < 100_000_000 => ['bad', 'Only '.Number::fileSize($free).' of free space', 'Make some room first: a change keeps a copy of what you had.'],
            default => ['ok', Number::fileSize($free, 1).' of free space', 'An install keeps a copy of what you had, and a backup when tables change.'],
        };
        foreach (['zip' => 'unpack', 'curl' => 'download'] as $ext => $does) {
            if (! extension_loaded($ext)) {
                $out[] = ['bad', "PHP’s {$ext} extension is missing", "It’s needed to {$does} extensions. Ask your host to turn it on."];
            }
        }
        if ($writes && Sets::exposed()) {
            $out[] = ['bad', 'The storage folder is open to everyone', 'Point your web address at the “public” folder. Until then nothing can be installed.'];
        }
        $memory = ini_parse_quantity((string) ini_get('memory_limit'));
        $out[] = match (true) {
            $memory > 0 && $memory < 128 * 1024 ** 2 => ['bad', 'PHP has '.Number::fileSize($memory).' of memory', 'That may not be enough. Ask your host for 128 MB or more.'],
            $memory > 0 && $memory < 256 * 1024 ** 2 => ['note', 'PHP has '.Number::fileSize($memory).' of memory', 'Enough for most extensions. If it runs out, nothing changes.'],
            default => ['ok', $memory > 0 ? 'PHP has '.Number::fileSize($memory).' of memory' : 'PHP has no memory limit', 'Enough for many extensions together.'],
        };
        if (! function_exists('proc_open')) {
            $out[] = ['ok', 'PHP can’t start other programs', 'That’s fine: installing never needs it.'];
        }

        return $out;
    }

    private function canWrite(): bool
    {
        try {
            Sets::prepare();
            Disk::put(Sets::root().'/try.json', ['ok' => true]);

            return Disk::read(Sets::root().'/try.json') === ['ok' => true];
        } catch (Throwable) {
            return false;
        } finally {
            @unlink(Sets::root().'/try.json');
        }
    }

    private function answers(string $url): bool
    {
        try {
            return Http::withUserAgent('Forumwright')->timeout(8)->connectTimeout(5)->get($url)->status() < 500;
        } catch (Throwable) {
            return false;
        }
    }
}
