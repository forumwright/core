<?php

namespace Forumwright\Admin\Widgets;

use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Federation\Fed;
use Forumwright\Live\Live;
use Forumwright\Mail\Delivery;
use Forumwright\Mail\MailSetup;
use Forumwright\Models\User;
use Forumwright\Pages\Renderer;
use Forumwright\Settings\Settings;
use Forumwright\Support\MissedTasks;
use Forumwright\Support\OpenFiles;
use Forumwright\Support\Pro;
use Forumwright\Support\Release;
use Forumwright\Support\SiteAddress;
use Forumwright\Update\Updates;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

/**
 * What this site runs on, and whether its background parts are alive (the queue, the scheduler, live updates),
 * plus Clear cache: the caches, the published assets and the database's migrations, in one go (like Flarum 2).
 */
final class SiteOverview extends Widget
{
    public const BEAT = 'forumwright:scheduler-beat';

    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected string $view = 'forumwright::admin.widgets.site-overview';

    /** @var list<array{step: string, ok: bool, ms: int}> */
    public array $ran = [];

    /** @return list<array{label: string, value: string, state: string, hint?: string|null, code?: string}> */
    public function rows(): array
    {
        $db = DB::connection();
        $driver = $db->getDriverName();
        try {
            $version = (string) $db->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
        } catch (Throwable) {
            $version = '';
        }
        $names = ['mysql' => 'MySQL', 'mariadb' => 'MariaDB', 'pgsql' => 'PostgreSQL', 'sqlite' => 'SQLite'];
        $queue = (string) config('queue.default');
        $pending = $failed = null;
        try {
            if ($queue === 'database') {
                $pending = DB::table((string) config('queue.connections.database.table', 'jobs'))->count();
            }
            $failed = DB::table('failed_jobs')->count();
        } catch (Throwable) {
        }
        $beat = Cache::get(self::BEAT);
        $beatAgo = is_int($beat) ? time() - $beat : null;
        $redis = null;
        if (in_array('redis', [config('cache.default'), $queue, config('session.driver')], true)) {
            try {
                $redis = (bool) Redis::connection()->ping();
            } catch (Throwable) {
                $redis = false;
            }
        }
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        $rows = [
            ['label' => 'Forumwright', 'value' => ucfirst(Updates::current()).' · '.(app(Pro::class)->active() ? 'Pro' : 'Free'), 'state' => 'ok'],
            ['label' => 'PHP', 'value' => PHP_VERSION, 'state' => version_compare(PHP_VERSION, '8.3.0', '>=') ? 'ok' : 'bad'],
            ['label' => 'Database', 'value' => trim(($names[$driver] ?? $driver).' '.preg_replace('/^(\d+\.\d+\.\d+).*$/', '$1', $version)), 'state' => $driver === 'sqlite' ? 'warn' : 'ok', 'hint' => $driver === 'sqlite' ? 'Fine to try things out; use MariaDB, MySQL or PostgreSQL for a real community.' : null],
            ['label' => 'Cache', 'value' => ucfirst((string) config('cache.default')), 'state' => 'ok'],
            ['label' => 'Queue', 'value' => ucfirst($queue).($pending !== null ? ' · '.number_format($pending).' waiting' : '').($failed ? ' · '.number_format($failed).' failed' : ''),
                'state' => $queue === 'sync' ? 'warn' : ($failed ? 'warn' : 'ok'), 'hint' => $queue === 'sync' ? 'Emails and federation run while pages load. Run a queue worker for a busy community.' : ($failed ? 'Some background jobs failed: see storage/logs.' : null)],
            ['label' => 'Scheduler', 'value' => $beatAgo === null ? 'Not seen yet' : ($beatAgo < 180 ? 'Running' : 'Last ran '.now()->subSeconds($beatAgo)->diffForHumans()),
                'state' => $beatAgo === null || $beatAgo >= 5400 ? 'bad' : ($beatAgo < 180 ? 'ok' : 'warn')]
            + ($beatAgo === null || $beatAgo >= 5400 ? ['hint' => 'Emails, digests, backups and clean-ups wait for it. Add this line to your host’s cron jobs, every minute:', 'code' => MissedTasks::cronLine()]
                : ($beatAgo < 180 ? [] : ['hint' => 'Everything still runs, only later. If your host allows it, run the cron job every minute.'])),
        ];
        if ($file = app(OpenFiles::class)->open()) {
            array_unshift($rows, ['label' => 'Your files', 'value' => 'Open to everyone', 'state' => 'bad', 'hint' => ($file === '.env' ? 'Anyone can read your settings and your database password. ' : 'Anyone can open files in your site’s main folder. ')
                .'In your host’s panel, point your domain at the folder “public” inside Forumwright’s folder, or ask your host to.'.($file === '.env' ? ' Then change the database password.' : '').' This warning goes away within an hour after that. Try the address yourself:', 'code' => rtrim((string) config('app.url'), '/').'/'.$file]);
        }
        if (($trouble = Release::trouble()) !== null) {
            array_unshift($rows, ['label' => 'Scripts and styles', 'value' => 'From the version before', 'state' => 'warn', 'hint' => $trouble.' Let PHP write to the public folder, or run “php artisan forumwright:after-update” as a user who can. It’s tried again every minute.']);
        }
        if ($dropped = (array) config('trustedproxy.dropped')) {
            array_unshift($rows, ['label' => 'Proxies', 'value' => Str::limit(implode(', ', $dropped), 60), 'state' => 'warn', 'hint' => 'FW_TRUSTED_PROXIES in the .env file has something in it that isn’t an address, or a range that’s far too wide. It’s ignored. Write addresses, ranges like 203.0.113.0/24 or the word cloudflare, with commas, and press “Clear cache”. Without the right ones, all visitors can count as one person.']);
        }
        if (SiteAddress::differs()) {
            array_unshift($rows, ['label' => 'Address', 'value' => SiteAddress::root(), 'state' => 'warn', 'hint' => 'You’re on '.request()->root().', but links in emails go to the address above. If that’s wrong, change APP_URL in the .env file and press “Clear cache”.']);
        }
        if ($redis !== null) {
            $rows[] = ['label' => 'Redis', 'value' => $redis ? 'Connected' : 'Not reachable', 'state' => $redis ? 'ok' : 'bad'];
        }
        $rows[] = ['label' => 'Live updates', 'value' => Live::enabled() ? 'WebSocket push' : 'Polling every 15 seconds', 'state' => 'ok'];
        $rows[] = ['label' => 'Federation', 'value' => app(Fed::class)->enabled() ? 'On' : 'Off', 'state' => 'ok'];
        $mail = app(MailSetup::class);
        $failing = app(Settings::class)->get('mail.failing');
        $rest = is_array(app(Settings::class)->get(Delivery::REST));
        $rows[] = ['label' => 'Email', 'value' => $mail->goes() === 'real' ? $mail->name() : 'Not set up', 'state' => $mail->goes() !== 'real' ? 'warn' : (is_array($failing) || $rest ? 'bad' : 'ok'),
            'hint' => $mail->goes() !== 'real' ? 'Nobody gets your emails: they go to a log file. Set it up in Admin → Email.' : match (true) {
                $rest => 'Your mail server takes no emails right now: see Admin → Email.',
                is_array($failing) => 'The last email didn’t leave: see Admin → Email.',
                default => null,
            }];
        if (($trouble = (array) app(Settings::class)->get(Renderer::TROUBLE, [])) !== []) {
            $rows[] = ['label' => 'Pages', 'value' => count($trouble) === 1 ? 'One page has a block that can’t be drawn' : count($trouble).' pages have a block that can’t be drawn', 'state' => 'bad', 'hint' => 'Visitors see how it looked before, or the page without it. See Admin → Pages.'];
        }
        if ($free !== false && $total) {
            $rows[] = ['label' => 'Disk', 'value' => self::bytes((int) $free).' free of '.self::bytes((int) $total), 'state' => $free / $total < 0.1 ? 'warn' : 'ok'];
        }
        if (config('app.debug')) {
            $rows[] = ['label' => 'Debug mode', 'value' => 'On', 'state' => app()->isProduction() ? 'bad' : 'warn', 'hint' => 'Turn APP_DEBUG off on a live site: error pages show your settings.'];
        }

        return $rows;
    }

    /** Clear cache: every cache, assets published again, the database brought up to date. */
    public function clearCache(): void
    {
        $me = auth()->user();
        abort_unless($me instanceof User && app(AccessResolver::class)->can($me, 'settings.manage'), 403);
        $this->ran = [];
        $steps = [
            'Cleared the caches' => fn () => Artisan::call('optimize:clear'),
            'Published assets' => fn () => Artisan::call('filament:assets'),
            'Ran migrations' => fn () => Artisan::call('migrate', ['--force' => true]),
        ];
        if (app()->isProduction()) {
            $steps['Rebuilt the fast caches'] = fn () => Artisan::call('optimize');
        }
        foreach ($steps as $step => $run) {
            $t = hrtime(true);
            try {
                $ok = $run() === 0;
            } catch (Throwable $e) {
                report($e);
                $ok = false;
            }
            $this->ran[] = ['step' => $step, 'ok' => $ok, 'ms' => (int) ((hrtime(true) - $t) / 1e6)];
        }
        app(AuditLog::class)->record($me, 'site.cache');
        $bad = collect($this->ran)->where('ok', false)->count();
        Notification::make()->title($bad ? 'Some steps failed: see storage/logs.' : 'Cache cleared, assets published, database up to date.')
            ->{$bad ? 'danger' : 'success'}()->send();
    }

    private static function bytes(int $b): string
    {
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $i => $u) {
            if ($b < 1024 ** ($i + 1) || $u === 'TB') {
                return number_format($b / 1024 ** $i, $i ? 1 : 0).' '.$u;
            }
        }

        return $b.' B';
    }
}
