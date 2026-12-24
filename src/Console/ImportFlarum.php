<?php

namespace Forumwright\Console;

use Forumwright\Import\ForumImporter;
use Forumwright\Import\ImportedAreas;
use Forumwright\Import\ImportSource;
use Forumwright\Import\RunImport;
use Illuminate\Console\Command;

/** An import from the command line, for big communities: the same steps as Admin → Import, with progress. Circle and Skool use the token or export saved there. */
final class ImportFlarum extends Command
{
    protected $signature = 'forumwright:import {from? : flarum, phpbb, xenforo, discourse, circle or skool (default: the one saved in Admin → Import)} {--host=127.0.0.1} {--port=3306} {--database=} {--username=} {--prefix=} {--driver=mysql}
        {--avatars-from= : the old forum\'s address, to copy avatars} {--no-staff : don\'t give Flarum\'s admins and mods their roles}';

    protected $description = 'Bring a community over from Flarum, phpBB, XenForo, Discourse, Circle or Skool, the same as Admin → Import. Safe to run again.';

    protected $aliases = ['forumwright:import-flarum'];

    public function handle(ImportSource $source): int
    {
        $saved = $source->details()['source'];
        $from = (string) ($this->argument('from') ?? $saved);
        if (! array_key_exists($from, ImportSource::SOURCES)) {
            $this->error('From flarum, phpbb, xenforo, discourse, circle or skool.');

            return self::FAILURE;
        }
        $database = in_array(ImportSource::SOURCES[$from]['driver'], ['mysql', 'pgsql'], true);
        // Never run a different source than the one asked for: without connection options, it has to be the saved one.
        if ($from !== $saved && ! ($database && $this->option('database'))) {
            $name = ImportSource::SOURCES[$from]['name'];
            $this->error($database
                ? 'Admin → Import is set up for '.ImportSource::SOURCES[$saved]['name'].". Set up {$name} there first, or pass --database (and the other connection options)."
                : 'Admin → Import is set up for '.ImportSource::SOURCES[$saved]['name'].". Set up {$name} there first: its ".($from === 'circle' ? 'API token' : 'members export').' is saved on that page.');

            return self::FAILURE;
        }
        if ($database && $this->option('database')) {
            $source->save(['source' => $from, 'driver' => $this->option('driver'), 'host' => $this->option('host'), 'port' => (int) $this->option('port'),
                'database' => $this->option('database'), 'username' => $this->option('username'), 'prefix' => (string) $this->option('prefix'),
                'password' => (string) $this->secret('Password for the '.ImportSource::SOURCES[$from]['name'].' database (leave empty for none)'),
                'avatars_from' => (string) $this->option('avatars-from'), 'keep_staff' => ! $this->option('no-staff')]);
        }
        $importer = $source->importer();
        foreach ($importer->survey() as $what => $n) {
            $this->line(str_pad(ucfirst($what), 14).number_format($n));
        }
        if ($closed = $importer->closedAreas()) {
            $this->warn(count($closed).' of its areas come over for admins only at first, because guests couldn’t read them there or it doesn’t say: '.implode(', ', array_slice($closed, 0, 50)).(count($closed) > 50 ? '…' : ''));
        }
        if (($moving = $importer->moving())['count'] > 0) {
            $this->warn('This run moves '.number_format($moving['count']).' discussions that are open here out of '.implode(', ', array_slice($moving['from'], 0, 50)).', to tags for admins only, because guests couldn’t read them there.');
        }
        if ($importer->privateAsAWhole()) {
            $this->warn('Your old community was private as a whole. Members’ names and profiles can be seen here by everyone, and there’s no setting to close them yet.');
        }
        if (! $lock = RunImport::lock()) {
            $this->error('An import is at work already. Watch it at Admin → Import.');

            return self::FAILURE;
        }
        ForumImporter::restart($from);
        while ($importer->step()) {
            $s = ForumImporter::status();
            $this->output->write("\r".str_pad((string) $s['stage'], 12).' '.number_format((int) array_sum($s['counts'] ?? [])).' done   ');
        }
        fclose($lock);
        $this->newLine();
        if ($plain = ForumImporter::status()['plain'] ?? []) {
            $this->warn(ForumImporter::many($plain).' posts came over as plain text, because their formatting couldn’t be read (old ids): '.implode(', ', array_slice($plain, 0, 20)));
        }
        if ($cut = ForumImporter::status()['cut'] ?? []) {
            $this->warn(ForumImporter::many($cut).' very long posts came over cut, because the database wouldn’t make room (old ids): '.implode(', ', array_slice($cut, 0, 20)));
        }
        if (($private = app(ImportedAreas::class, ['source' => $from])->closed())->isNotEmpty()) {
            $this->warn('These tags are for private areas, for admins only until you let others in at Admin → Import or Admin → Tags: '.$private->take(50)->pluck('name')->implode(', '));
        }
        if ($part = ForumImporter::status()['part_staff'] ?? []) {
            $this->warn(count($part).' members looked after a part of it there, and got no role here. Admin → Import names them.');
        }
        $this->info('Done. Running it again later only brings what is new.');

        return self::SUCCESS;
    }
}
