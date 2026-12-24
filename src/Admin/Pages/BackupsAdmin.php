<?php

namespace Forumwright\Admin\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Hero;
use Forumwright\Backup\Backups;
use Forumwright\Backup\OldKeyGone;
use Forumwright\Federation\Keys;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\Pro;
use Forumwright\Support\TimeLimit;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Admin → Backups, for owners only (a backup holds everyone's data): back up now, the list with download, restore and
 * delete, and the nightly backups' settings. Restoring onto a new server is the CLI's job (forumwright:restore).
 */
final class BackupsAdmin extends Page
{
    protected string $view = 'forumwright::admin.backups';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?string $navigationLabel = 'Backups';

    protected static ?string $title = 'Backups';

    protected static ?string $slug = 'backups';

    protected static ?int $navigationSort = 97;

    public bool $nightly = true;

    public bool $nightlyFiles = true;

    public int $keep = 7;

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
            $r = $backups->restore($name);
            Notification::make()->title('Restored.')->body("{$r['rows']} rows and {$r['files']} files are back. What was here before is saved as {$r['safety']}.")->success()->persistent()->send();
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

    /** The old APP_KEY isn't coming back: what the site made itself and can't read any more is made anew, and the note goes. */
    public function oldKeyGone(Backups $backups, Keys $keys, AuditLog $audit): void
    {
        $me = auth()->user();
        abort_unless($me instanceof User && self::isOwner($me), 403);
        if (! $backups->keyMissing()) {
            Notification::make()->title('Everything can be read already.')->success()->send();

            return;
        }
        try {
            $reads = filled($me->getAppAuthenticationSecret());
        } catch (DecryptException) {
            $reads = false;
        }
        if (! $reads) { // a wrong key in .env right now is likelier than a lost one
            Notification::make()->title('Nothing was changed')->body('Your own authenticator app can’t be checked with this site’s APP_KEY either, so the key in the .env file may be the wrong one. Look at that first.')->danger()->persistent()->send();

            return;
        }
        try {
            DB::transaction(function () use ($keys, $audit, $me): void {
                $keys->forgetUnreadable();
                event(new OldKeyGone);
                $audit->record($me, 'backup.old_key_gone');
            });
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Nothing was changed')->body('Something else went wrong. The log says what.')->danger()->persistent()->send();

            return;
        }
        Backups::settled();
        $pro = app(Pro::class)->active();
        Notification::make()->title('New keys are made when they’re needed')
            ->body('Still yours to do: enter the email password again, and the one for the mailbox replies come in to, in Email.'
                .($pro ? ' The same goes for the Stripe keys in Payments, the password in Search and the bots’ tokens in Networks.' : '')
                .' Other members with an authenticator app can’t sign in until you run php artisan forumwright:reset-authenticator with their email address.')
            ->success()->persistent()->send();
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
        $keyMissing = isset($restored['rows']) && app(Backups::class)->keyMissing();
        if (! isset($restored['rows']) || (! $keyMissing && $restored['finished_at'] <= now()->subDays(7)->getTimestamp())) { // news for a week, but the key stays until it's settled
            $restored = null;
        }

        return [
            'hero' => $this->hero($usable),
            'backups' => array_map(fn ($b) => $b + ['download' => URL::temporarySignedRoute('forumwright.backups.download', now()->addMinutes(10), ['name' => $b['name']])], $list),
            'path' => Backups::dir(),
            'restored' => $restored,
            'keyMissing' => $keyMissing,
            'pro' => app(Pro::class)->active(),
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
