<?php

namespace Forumwright\Admin\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Admin\Concerns\MakesNewKeys;
use Forumwright\Admin\Hero;
use Forumwright\Backup\Backups;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Passkeys\Passkeys;
use Forumwright\Passkeys\Site;
use Forumwright\Settings\Settings;
use Forumwright\Support\Pro;
use Forumwright\Support\TimeLimit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admin → Backups, for owners only (a backup holds everyone's data): back up now, the list with download, restore and
 * delete, and the nightly backups' settings. Restoring onto a new server is the CLI's job (forumwright:restore).
 */
final class BackupsAdmin extends Page
{
    use MakesNewKeys;

    protected string $view = 'forumwright::admin.backups';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?string $navigationLabel = 'Backups';

    protected static ?string $title = 'Backups';

    protected static ?string $slug = 'backups';

    protected static ?int $navigationSort = 97;

    public bool $nightly = true;

    public bool $nightlyFiles = true;

    public int $keep = 7;

    /** The owner's word that the tables Forumwright didn't make are its own: only then a restore goes on. */
    public bool $oursToo = false;

    public static function canAccess(): bool
    {
        $me = auth()->user();

        return $me instanceof User && self::isOwner($me);
    }

    public static function isOwner(User $user): bool
    {
        return app(AccessResolver::class)->rolesFor($user)->contains(fn (Role $r) => $r->grants_all);
    }

    public function mount(Settings $settings): void
    {
        $this->nightly = (bool) $settings->get('backups.nightly', true);
        $this->nightlyFiles = (bool) $settings->get('backups.nightly_files', true);
        $this->keep = max(1, (int) $settings->get('backups.keep_nightly', 7));
    }

    public function backUp(bool $files, Backups $backups): void
    {
        TimeLimit::raise(0);
        try {
            $name = $backups->create('manual', $files);
            Notification::make()->title('Backed up.')->body($name)->success()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('The backup didn’t finish')->body($e->getMessage())->danger()->persistent()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('database')->label('Back up the database only')->color('gray')->action(fn () => $this->backUp(false, app(Backups::class)))];
    }

    public function restore(string $name, Backups $backups): void
    {
        TimeLimit::raise(0);
        try {
            $r = $backups->restore($name, strangers: $this->oursToo ? Backups::OURS : Backups::STOP);
            Notification::make()->title('Restored.')->body($r['rows'].' '.Str::plural('row', $r['rows'])." and {$r['files']} ".Str::plural('file', $r['files'])." are back. What was here before is saved as {$r['safety']}.")->success()->persistent()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('The restore stopped')->body(Backups::plainly($e))->danger()->persistent()->send();
        }
        $this->redirect(self::getUrl());
    }

    public function remove(string $name, Backups $backups): void
    {
        try {
            $backups->delete(basename($backups->path($name)));
            Notification::make()->title('Backup deleted.')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function saveSettings(Settings $settings): void
    {
        $this->keep = max(1, min(60, $this->keep));
        $settings->set('backups.nightly', $this->nightly);
        $settings->set('backups.nightly_files', $this->nightlyFiles);
        $settings->set('backups.keep_nightly', $this->keep);
        Notification::make()->title('Saved.')->success()->send();
    }

    protected function getViewData(): array
    {
        $list = app(Backups::class)->list();
        $usable = array_values(array_filter($list, fn ($b) => ! in_array($b['reason'], ['broken', 'renamed'], true)));
        $restored = Backups::finished();
        $keyMissing = self::oldKeyMissing();
        if (! isset($restored['rows']) || (! $keyMissing && $restored['finished_at'] <= now()->subDays(7)->getTimestamp())) { // news for a week, but the key stays until it's settled
            $restored = null;
        }

        return [
            'hero' => $this->hero($usable),
            'backups' => array_map(fn ($b) => $b + ['download' => URL::temporarySignedRoute('forumwright.backups.download', now()->addMinutes(10), ['name' => $b['name']])], $list),
            'path' => Backups::dir(),
            'strangers' => app(Backups::class)->strangers(),
            'restored' => $restored,
            'keyMissing' => $keyMissing,
            'pro' => app(Pro::class)->active(),
            'onlyPasskeys' => app(Passkeys::class)->onlyHere(), 'passkeysOn' => Site::wide(),
        ];
    }

    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1073741824 => number_format($bytes / 1073741824, 1).' GB',
            $bytes >= 1048576 => number_format($bytes / 1048576, 1).' MB',
            default => max(1, (int) round($bytes / 1024)).' KB',
        };
    }

    /** @param  list<array{size: int, created_at: Carbon, reason: string, ...}>  $list  newest first, only what can be put back */
    private function hero(array $list): Hero
    {
        $nightly = (bool) app(Settings::class)->get('backups.nightly', true);
        $keep = max(1, (int) app(Settings::class)->get('backups.keep_nightly', 7));
        $night = collect($list)->firstWhere('reason', 'nightly')['created_at'] ?? null;
        $late = $nightly && $night !== null && $night->lt(now()->subHours(49)); // one missed night isn't it yet
        $n = count($list);
        $rings = [
            ['v' => $n, 'c' => $n > 0 ? 'ok' : 'wait', 't' => $n === 1 ? 'backup kept' : 'backups kept'],
            ['icon' => $nightly ? 'moon' : 'no-symbol', 'c' => ! $nightly ? 'off' : ($late ? 'wait' : 'ok'), 't' => $nightly ? 'every night' : 'nightly is off'],
            $n > 0 ? ['v' => preg_replace('/(\d\d)\.\d/', '$1', self::size((int) array_sum(array_column($list, 'size')))), 't' => 'in all'] : ['v' => $keep, 't' => 'nights to keep'],
        ];

        return match (true) {
            $n === 0 => new Hero('needs', 'circle-stack', 'No backups yet', $nightly ? 'The first one is made tonight. Or make one now.' : 'Make one now, or turn nightly backups on below.', ['wait', 'Needs you'], $rings),
            $late => new Hero('needs', 'circle-stack', 'The last nightly backup is old', 'It’s from '.$night->diffForHumans().'. Is the site’s cron job still running?', ['wait', 'Needs you'], $rings),
            default => new Hero('good', 'circle-stack', 'Backed up '.$list[0]['created_at']->diffForHumans(), 'Every update backs up the database first, and puts it back if the update fails.',
                $nightly ? ($night === null ? null : ['ok', 'Working']) : ['off', 'Nightly is off'], $rings),
        };
    }
}
