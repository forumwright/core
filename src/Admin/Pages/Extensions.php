<?php

namespace Forumwright\Admin\Pages;

use Filament\Navigation\NavigationManager;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Backup\Backups;
use Forumwright\Extensions\Catalog;
use Forumwright\Extensions\Extension;
use Forumwright\Extensions\ExtensionManager;
use Forumwright\Extensions\Health;
use Forumwright\Extensions\Installs;
use Forumwright\Extensions\Job;
use Forumwright\Extensions\Refused;
use Forumwright\Extensions\Remembered;
use Forumwright\Extensions\Sets;
use Forumwright\Extensions\Sources;
use Forumwright\Extensions\Watch;
use Forumwright\Forumwright;
use Forumwright\ForumwrightServiceProvider;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\View\Icons;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use RuntimeException;
use Throwable;

/**
 * Admin → Extensions: what's installed, what there is, updates, and whether this server can do it. Whoever may change the
 * site turns extensions on and off; only an owner brings new code in, changes it or takes it out.
 *
 * Nothing outside is asked while the page opens: it asks for itself, after it's there.
 */
final class Extensions extends Page
{
    use ChangesTheSite;

    /** What was on before someone turned everything off. */
    private const WERE_ON = 'extensions.were_on';

    protected string $view = 'forumwright::admin.extensions';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?string $navigationLabel = 'Extensions';

    protected static ?string $title = 'Extensions';

    protected static ?string $slug = 'extensions';

    protected static ?int $navigationSort = 91;

    #[Url(except: 'installed')]
    public string $tab = 'installed';

    #[Url(as: 'q', except: '')]
    public string $words = '';

    #[Url(except: '')]
    public string $kind = '';

    #[Url(as: 'extension', except: '')]
    public string $open = '';

    public int $page = 1;

    public bool $adding = false;

    /** @var array{url?: string, vendors?: string, user?: string, key?: string, instead?: string} */
    public array $source = [];

    /** The page is there: now it may ask Packagist. */
    public bool $ready = false;

    public static function getNavigationBadge(): ?string
    {
        // One kind at a time: a red number is only ever about security.
        $found = app(Watch::class)->found();
        $n = count($found['risks'] ?: $found['newer']);

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        $found = app(Watch::class)->found();
        $say = array_filter([[count($found['risks']), 'security problem'], [count($found['newer']), 'update']], fn (array $s) => $s[0] > 0);

        return $say === [] ? null : implode(', ', array_map(fn (array $s) => $s[0].' '.Str::plural($s[1], $s[0]), $say));
    }

    public static function getNavigationBadgeColor(): string
    {
        return app(Watch::class)->found()['risks'] !== [] ? 'danger' : 'warning';
    }

    public function mount(): void
    {
        if (! in_array($this->tab, ['installed', 'browse', 'updates', 'server'], true)) {
            $this->tab = 'installed';
        }
        $job = Job::read();
        if (($job['phase'] ?? null) === 'done' && ! ($job['seen'] ?? false)) {
            Job::save(['seen' => true] + $job);
            Notification::make()->title(match ($job['kind']) {
                'install' => 'Installed.', 'update' => 'Updated.', 'remove' => 'Removed.', 'turn-on' => 'It’s on.', default => 'Done.'
            })->body((string) ($job['note'] ?? 'Your site was checked and it answers.'))->success()->send();
        }
    }

    public function load(): void
    {
        $this->ready = true;
        match ($this->tab) {
            'installed' => app(Watch::class)->look(),
            'updates' => app(Watch::class)->look(older: 3600),
            default => null,
        };
    }

    /** Pressed too soon after the last look: this many seconds later the page looks by itself. */
    #[Locked]
    public int $soon = 0;

    /** "Look again": Packagist is asked at most once a minute, however many of the staff press it. */
    public function lookAgain(): void
    {
        $this->ready = true;
        $this->soon = Sets::current() === null ? 0 : app(Watch::class)->wait(60);
        if ($this->soon === 0) {
            app(Watch::class)->look(older: 60);
        }
    }

    public function show(string $tab): void
    {
        $this->tab = in_array($tab, ['installed', 'browse', 'updates', 'server'], true) ? $tab : 'installed';
        $this->open = '';
        $this->page = 1;
        $this->soon = 0;
        $this->load();
    }

    public function look(string $package): void
    {
        $this->open = Catalog::isName($package) ? $package : '';
    }

    public function details(string $package): void
    {
        $this->show('browse');
        $this->look($package);
    }

    public function updatedWords(): void
    {
        $this->page = 1;
        $this->open = '';
    }

    public function turnOff(string $id): void
    {
        app(Installs::class)->turnOff($id);
        Notification::make()->title('Turned off.')->body('Its data stays. You can turn it on again at any time.')->success()->send();
    }

    public function turnOn(string $id): void
    {
        $this->begin(fn (Installs $i) => $i->turnOn($id));
    }

    public function install(string $package): void
    {
        $this->ownersOnly();
        $this->begin(fn (Installs $i) => $i->install($package));
    }

    /** @param list<string> $packages */
    public function update(array $packages): void
    {
        $this->ownersOnly();
        $this->begin(fn (Installs $i) => $i->update(array_values(array_filter($packages, Catalog::isName(...)))));
    }

    public function remove(string $package, bool $withData): void
    {
        $this->ownersOnly();
        $this->begin(fn (Installs $i) => $i->remove($package, $withData));
    }

    public function undoLast(): void
    {
        $this->ownersOnly();
        $this->begin(fn (Installs $i) => $i->undoLast());
    }

    /**
     * On purpose not ownersOnly(): whoever may open this page finishes what an owner started, or it would wait for the cron job. It
     * takes no arguments, so nobody can choose what.
     */
    public function carryOn(): void
    {
        $token = app(Installs::class)->carryOn();
        if ($token !== null) {
            $this->dispatch('fw-extension-change', token: $token);
        }
    }

    public function seen(): void
    {
        $job = Job::read();
        if (($job['phase'] ?? null) === 'failed') {
            Job::save(['seen' => true] + $job);
        }
    }

    public function turnAllOff(): void
    {
        $installs = app(Installs::class);
        app(Settings::class)->set(self::WERE_ON, $were = app(ExtensionManager::class)->enabledIds());
        foreach ($were as $id) {
            $installs->turnOff($id);
        }
        Notification::make()->title('All extensions are off for everyone.')->body('Turn them back on one at a time to find the one.')->success()->send();
    }

    public function turnAllOn(): void
    {
        $manager = app(ExtensionManager::class);
        $ids = array_values(array_filter($this->wereOn($manager), fn (string $id) => $manager->incompatibility($manager->all()[$id]) === null));
        if ($ids !== []) {
            $this->begin(fn (Installs $i) => $i->turnOn(...$ids));
        }
    }

    /** The tables of an extension that isn't here anymore, and with them whatever it kept about anybody. */
    public function eraseData(string $id): void
    {
        $this->ownersOnly();
        $this->begin(fn (Installs $i) => $i->eraseData($id));
    }

    /**
     * Data of extensions that were removed, and how many erased accounts wait for one of them.
     *
     * @return list<array{name: string, waiting: int, id: string, folders: list<string>}>
     */
    private function leftBehind(ExtensionManager $manager): array
    {
        $waiting = Remembered::waiting();
        $left = array_diff_key(app(Installs::class)->data(), $manager->all(), array_flip($manager->enabledIds()));

        return array_map(fn (string $id, array $d) => ['name' => (string) ($d['name'] ?? $d['package']), 'waiting' => $waiting[$id] ?? 0, 'id' => $id, 'folders' => $d['folders'] ?? []], array_keys($left), $left);
    }

    public function rebuild(): void
    {
        $this->ownersOnly();
        $this->begin(fn (Installs $i) => $i->rebuild());
    }

    /** Its files are gone for good: it's not on anymore either. */
    public function forgetGone(): void
    {
        $manager = app(ExtensionManager::class);
        foreach (array_keys($this->gone($manager)) as $id) {
            $manager->disable($id);
        }
    }

    /**
     * On, and not here: a backup from another server, or a folder someone removed.
     *
     * @return array<string, string> id => name
     */
    private function gone(ExtensionManager $manager): array
    {
        $data = app(Installs::class)->data();
        $out = [];
        foreach (array_diff($manager->enabledIds(), array_keys($manager->all())) as $id) {
            $out[$id] = (string) ($data[$id]['name'] ?? $id);
        }

        return $out;
    }

    /** @return list<string> what was on when everything was turned off, is still here, and is off */
    private function wereOn(ExtensionManager $manager): array
    {
        $were = app(Settings::class)->get(self::WERE_ON, []);

        return array_values(array_diff(array_filter(is_array($were) ? $were : [], fn ($id) => is_string($id) && isset($manager->all()[$id])), $manager->enabledIds()));
    }

    public function addSource(): void
    {
        $this->ownersOnly();
        try {
            app(Sources::class)->add($this->source['url'] ?? '', $this->source['vendors'] ?? '', $this->source['user'] ?? '', $this->source['key'] ?? '', $this->source['instead'] ?? null);
        } catch (Refused $e) {
            $this->addError('source', $e->getMessage());

            return;
        } finally {
            $this->source['key'] = ''; // not sent back to the browser
        }
        $this->source = [];
        $this->adding = false;
        Notification::make()->title('Source saved.')->body('Search for a package name from it under Browse.')->success()->send();
    }

    /** Its key can't be read anymore: the same source, with the key typed again. */
    public function keyAgain(string $id): void
    {
        $this->ownersOnly();
        foreach (app(Sources::class)->all() as $s) {
            if ($s['id'] === $id) {
                $this->source = ['url' => $s['url'], 'vendors' => implode(', ', $s['vendors']), 'user' => $s['user'] === 'token' ? '' : $s['user'], 'key' => '', 'instead' => $id];
                $this->adding = true;
            }
        }
    }

    public function removeSource(string $id): void
    {
        $this->ownersOnly();
        app(Sources::class)->remove($id);
        Notification::make()->title('Source removed.')->body('What you installed from it stays, without updates.')->success()->send();
    }

    /** @param \Closure(Installs): string $start */
    private function begin(\Closure $start): void
    {
        try {
            $token = $start(app(Installs::class));
        } catch (RuntimeException $e) { // refused, or the folder can't be written to
            Notification::make()->title('Nothing was changed.')->body($e->getMessage())->danger()->persistent()->send();

            return;
        }
        $this->dispatch('fw-extension-change', token: $token);
    }

    private static function owner(): bool
    {
        $me = auth()->user();

        return $me instanceof User && BackupsAdmin::isOwner($me);
    }

    private function ownersOnly(): void
    {
        abort_unless(self::owner(), 403);
    }

    /**
     * Its own place in the admin, when it's running and has one this person may open.
     *
     * @return array{settings: ?string, number: ?string, tip: ?string}
     */
    private function settingsOf(ExtensionManager $manager, Extension $ext): array
    {
        $out = ['settings' => null, 'number' => null, 'tip' => null];
        if (! isset($manager->running()[$ext->id])) {
            return $out;
        }
        try {
            $menu = app(NavigationManager::class);
            $out['settings'] = $menu->settings($ext->id);
            $with = array_values(array_filter($menu->of($ext->id), fn (array $p): bool => filled($p['badge'])));
            $out['number'] = implode(' + ', array_column($with, 'badge')) ?: null;
            $out['tip'] = implode(', ', array_filter(array_column($with, 'tip'))) ?: null;
        } catch (Throwable $e) {
            report($e); // its page is broken, this one isn't
        }

        return $out;
    }

    /** @return array<string, array<string, mixed>> id => what the live set says about it */
    private function installed(): array
    {
        return ($set = Sets::current()) === null ? [] : Sets::extensions($set);
    }

    protected function getViewData(): array
    {
        $manager = app(ExtensionManager::class);
        $job = Job::read();
        $data = [
            'owner' => self::owner(), 'safeMode' => $manager->inSafeMode(), 'icon' => fn (string $name, int $size = 24) => Icons::svg($name, $size),
            'safeModeUrl' => url('/').'?safe-mode='.ForumwrightServiceProvider::safeModeKey(), 'safeModeOffUrl' => url('/').'?safe-mode=off', 'newer' => $newer = ($found = app(Watch::class)->found())['newer'], 'risks' => $found['risks'], 'job' => $job, 'allOff' => (bool) config('forumwright.safe_mode'),
            'said' => ExtensionManager::plain(...),
            'bare' => fn (?string $text): string => (string) preg_replace('~(?:\S*?/)?storage/extensions/sets/[a-f0-9]{16}/vendor/~', '', str_replace([storage_path().'/', base_path().'/'], ['storage/', ''], (string) $text)),
        ];
        if (Job::active($job)) {
            return $data + ['screen' => 'working', 'hero' => null, 'title' => $this->titleOf($job), 'idle' => Job::idle()];
        }
        if (($job['phase'] ?? null) === 'failed' && ! ($job['seen'] ?? false)) {
            return $data + ['screen' => 'failed', 'hero' => new Hero('needs', Icons::svg('undo', 28), 'We put that back. Your site is fine.', (string) ($job['message'] ?? ''), ['wait', 'Not done'])];
        }
        if ($this->tab === 'browse' && $this->open !== '') {
            $catalog = app(Catalog::class);
            $card = $this->ready ? $catalog->one($this->open) : null;

            return $data + ['screen' => 'one', 'hero' => null, 'card' => $card, 'refused' => $catalog->refused, 'has' => array_column($this->installed(), null, 'package')[$this->open] ?? null];
        }
        if ($this->tab === 'browse') {
            $found = $this->ready ? app(Catalog::class)->search($this->words, $this->page) : [];
            $cards = array_values(array_filter($found['cards'] ?? [], fn (array $c) => $this->kind === '' || $c['kind'] === $this->kind));

            return $data + ['screen' => 'browse', 'hero' => null, 'found' => $found, 'cards' => $cards, 'more' => $found['more'] ?? false, 'have' => array_column($this->installed(), 'package')];
        }
        if ($this->tab === 'server') {
            $lines = $this->ready ? app(Health::class)->look() : [];

            return $data + ['screen' => 'server', 'lines' => $lines, 'hero' => $this->serverHero($lines), 'sources' => array_map(fn (array $s) => $s + ['readable' => app(Sources::class)->readable($s)], app(Sources::class)->all())];
        }
        $rows = $this->rows($manager, $newer, $found['risks']);
        if ($this->tab === 'updates') {
            $n = count($newer);
            $canLook = Sets::current() !== null;
            $silent = app(Watch::class)->unanswered();
            $looked = $this->soon > 0 ? 'Looked less than a minute ago. In '.($this->soon === 1 ? '1 second' : $this->soon.' seconds').' it looks again by itself.' : trim(($silent ? 'Packagist doesn’t answer right now. ' : '').(! $found['at'] ? '' : 'Last looked '.($found['at'] > now()->getTimestamp() - 60 ? 'just now' : Carbon::createFromTimestamp($found['at'])->diffForHumans()).'.'));

            return $data + ['screen' => 'updates', 'canLook' => $canLook, 'looked' => $looked, 'rows' => array_filter($rows, fn (array $r) => $r['newer'] !== null), 'lately' => $this->lately(), 'canUndo' => Sets::previous() !== null, 'hero' => $n === 0
                ? ($silent && ! $found['at'] ? new Hero('idle', 'clock', 'We couldn’t look for updates yet', $looked)
                    : new Hero('good', 'check', 'Everything is up to date', $looked ?: ($canLook ? 'Looking now…' : 'Extensions you add from Browse are looked up here.'), ['ok', 'Up to date']))
                : new Hero('good', 'arrow-up', $n === 1 ? '1 update is ready' : $n.' updates are ready', ($n === 1 ? 'It works' : 'They work').' with your Forumwright '.Forumwright::version().'. A backup is made first when tables change.', ['ok', 'Ready'])];
        }

        $gone = $this->gone($manager);
        $wereOn = array_map(fn (string $id) => $manager->all()[$id]->name, $this->wereOn($manager));

        return $data + ['screen' => 'installed', 'rows' => $rows, 'gone' => $gone, 'left' => $this->leftBehind($manager), 'canRebuild' => $gone !== [] && is_file(Backups::extensionsFolder().'/composer.lock'), 'wereOn' => $wereOn, 'hero' => $this->hero($rows, $manager->inSafeMode())];
    }

    /**
     * @param  array<string, array<string, mixed>>  $newer
     * @param  array<string, list<array{title: string, link: ?string, in: string}>>  $risks
     * @return list<array{waiting: int, ext: Extension, package: ?string, enabled: bool, running: bool, failure: ?string, incompatible: ?string, newer: ?array<string, mixed>, risks: list<array{title: string, link: ?string, in: string}>, settings: ?string, number: ?string, tip: ?string}>
     */
    private function rows(ExtensionManager $manager, array $newer, array $risks): array
    {
        $enabled = $manager->enabledIds();
        $failures = $manager->failures();
        $installed = $this->installed();
        $waiting = Remembered::waiting();
        $rows = [];
        foreach ($manager->all() as $id => $ext) {
            $package = $installed[$id]['package'] ?? null;
            $rows[] = ['waiting' => $waiting[$id] ?? 0, 'ext' => $ext, 'package' => $package, 'enabled' => in_array($id, $enabled, true), 'running' => isset($manager->running()[$id]), 'failure' => $failures[$id] ?? null,
                'incompatible' => $manager->incompatibility($ext), 'newer' => $newer[$package ?? ''] ?? null, 'risks' => $risks[$package ?? ''] ?? [], ...$this->settingsOf($manager, $ext)];
        }
        // What's wrong first, then what waits for somebody, each by name.
        $first = fn (array $r): int => $r['failure'] || $r['incompatible'] || $r['risks'] !== [] ? 0 : ($r['newer'] !== null || $r['number'] !== null || ($r['waiting'] > 0 && ! $r['running']) ? 1 : 2);
        usort($rows, fn (array $a, array $b) => ($first($a) <=> $first($b)) ?: strnatcasecmp($a['ext']->name, $b['ext']->name));

        return $rows;
    }

    /** @return list<array{ok: bool, what: string, when: string}> */
    private function lately(): array
    {
        $lines = DB::table('audit_log')->where('action', 'like', 'extension.%')->orderByDesc('id')->limit(6)->get();
        $who = User::query()->whereIn('id', $lines->pluck('actor_id')->filter())->pluck('display_name', 'id');

        return array_values($lines->map(function (object $l) use ($who): array {
            $d = (array) json_decode((string) $l->details, true);
            $names = implode(', ', array_map(fn (array $c) => ($c['name'] ?? '?').(isset($c['from'], $c['to']) && $c['from'] !== $c['to'] ? " {$c['from']} to {$c['to']}" : ''), (array) ($d['changed'] ?? [])));
            $say = ['extension.install' => 'installed', 'extension.update' => 'updated', 'extension.remove' => 'removed', 'extension.turn-on' => 'turned on', 'extension.turn-off' => 'turned off', 'extension.put-back' => 'put back by itself', 'extension.undo-last' => 'The last change, undone', 'extension.rebuild' => 'Built again from a backup', 'extension.erase-data' => 'its data deleted'][$l->action] ?? '';
            $when = Carbon::parse($l->created_at);

            return ['ok' => $l->action !== 'extension.put-back', 'what' => trim(($names === '' ? '' : $names.', ').$say, ', '), 'when' => $when->isoFormat('LL').(isset($who[$l->actor_id]) ? ' by '.$who[$l->actor_id] : '').(isset($d['message']) ? ': '.$d['message'] : '')];
        })->all());
    }

    /** @param array<string, mixed> $job */
    private function titleOf(array $job): string
    {
        $name = $job['what'] === [] ? 'your extensions' : (app(ExtensionManager::class)->all()[Sets::idFor((string) $job['what'][0])] ?? null)->name ?? (string) $job['what'][0];

        return ['install' => 'Installing ', 'update' => 'Updating ', 'remove' => 'Removing ', 'turn-on' => 'Turning on ', 'undo-last' => 'Undoing the last change to ', 'rebuild' => 'Building again: ', 'erase-data' => 'Deleting what was left of '][$job['kind']].$name;
    }

    /** @param list<array{0: string, 1: string, 2: string}> $lines */
    private function serverHero(array $lines): Hero
    {
        $bad = count(array_filter($lines, fn (array $l) => $l[0] === 'bad'));

        return match (true) {
            $lines === [] => new Hero('idle', 'server', 'Looking at your server', 'This takes a few seconds.', ['off', 'Checking']),
            $bad > 0 => new Hero('needs', 'server', $bad === 1 ? 'One thing is in the way' : $bad.' things are in the way', 'Your site works. Installing extensions needs these changed first.', ['wait', 'Needs you']),
            default => new Hero('good', 'server', 'Your server can install extensions', 'Everything it needs was tried just now. It works in small steps, so slow hosting is fine.', ['ok', 'Ready']),
        };
    }

    /** @param  list<array{ext: Extension, enabled: bool, failure: ?string, risks: list<array<string, mixed>>}>  $rows */
    private function hero(array $rows, bool $safeMode): Hero
    {
        $rows = collect($rows);
        $broken = $rows->whereNotNull('failure');
        $risky = $rows->filter(fn (array $r) => $r['risks'] !== [] && $r['enabled']);
        $on = $rows->where('enabled', true)->whereNull('failure')->count();
        $off = $rows->count() - $on - $broken->count();
        $rings = [
            ['v' => $on, 'c' => $on > 0 ? 'ok' : 'off', 't' => 'on'],
            ['v' => $off, 'c' => 'off', 't' => 'off'],
            ...($broken->isEmpty() ? [] : [['v' => $broken->count(), 'c' => 'wait', 't' => 'stopped']]),
        ];

        return match (true) {
            (bool) config('forumwright.safe_mode') => new Hero('needs', 'shield-check', 'Extensions are off for everyone', 'FW_SAFE_MODE in the .env file keeps them off. Turn off the one that causes trouble, then take that line out.', ['wait', 'Safe mode'], $rings),
            $safeMode => new Hero('needs', 'shield-check', $on === 0 ? 'Safe mode: every extension is off' : 'Safe mode: extensions are off for you', $on === 0 ? 'For everyone now, not only for you. Turn them on one at a time to find the one that causes trouble.' : 'Everyone else still sees the site as it is. Turn off what’s causing trouble, then leave.', ['wait', 'Safe mode'], $rings),
            $rows->isEmpty() => new Hero('idle', 'puzzle-piece', 'No extensions yet', 'Forumwright works fine without any. They add to it.', ['off', 'None yet'], $rings),
            $risky->isNotEmpty() => new Hero('needs', 'shield-exclamation', $risky->count() === 1 ? $risky->first()['ext']->name.' has a known security problem' : $risky->count().' extensions have known security problems', 'Update it, or turn it off until there’s a version without it.', ['wait', 'Security'], $rings),
            $broken->isNotEmpty() => new Hero('needs', 'puzzle-piece',
                $broken->count() === 1 ? $broken->first()['ext']->name.' was turned off' : $broken->count().' extensions were turned off',
                ($broken->contains(fn (array $r) => ExtensionManager::plain($r['failure'])) ? 'You can read why below.' : ($broken->count() === 1 ? 'It caused an error.' : 'They caused errors.')).' The rest of your site kept working.', ['wait', 'Needs you'], $rings),
            $on === 0 => new Hero('idle', 'puzzle-piece', 'All your extensions are off', 'Turn on the ones you want to use.', ['off', 'Off'], $rings),
            default => new Hero('good', 'puzzle-piece', $on === 1 ? '1 extension is on' : $on.' extensions are on', 'None of them has stopped on an error.', ['ok', 'Working'], $rings),
        };
    }
}
