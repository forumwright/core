<?php

namespace Forumwright\Admin\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Hero;
use Forumwright\Extensions\Catalog;
use Forumwright\Extensions\ExtensionManager;
use Forumwright\Extensions\Sets;
use Forumwright\Update\Updater;
use Forumwright\Update\Updates as Releases;
use Illuminate\Support\Facades\Cookie;
use Throwable;

/** Admin → Updates: this copy's version, the newest signed release, one-click update and Undo. */
final class Updates extends Page
{
    protected string $view = 'forumwright::admin.updates';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?string $navigationLabel = 'Updates';

    protected static ?string $title = 'Updates';

    protected static ?string $slug = 'updates';

    protected static ?int $navigationSort = 96;

    /** The owner's, like Backups: an update and its Undo replace the site's code. */
    public static function canAccess(): bool
    {
        return BackupsAdmin::canAccess();
    }

    /** From the cache only: no request leaves the site to draw the menu. */
    public static function getNavigationBadge(): ?string
    {
        return Releases::available() !== null ? '1' : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return Releases::available()['security'] ?? false ? 'danger' : 'primary';
    }

    public function check(): void
    {
        $latest = Releases::latest(fresh: true);
        Notification::make()->title($latest === null ? 'Couldn’t get release information right now.' : (Releases::available() ? 'Forumwright '.$latest['version'].' is available.' : 'You’re up to date.'))
            ->{$latest === null ? 'warning' : 'success'}()->send();
    }

    protected function getHeaderActions(): array
    {
        // The hero's button installs an update that's there: looking again is up here then.
        return [Action::make('check')->label('Check now')->color('gray')->visible(fn () => ($a = Releases::available()) !== null && Updater::blocker($a) === null)->action(fn () => $this->check())];
    }

    public function update(): void
    {
        try {
            $go = Updater::prepare((array) Releases::available());
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('The update didn’t start')->body($e->getMessage())->danger()->persistent()->send();

            return;
        }
        Cookie::queue($go['cookie']);
        $this->redirect($go['url']);
    }

    public function undo(): void
    {
        try {
            $go = Updater::prepareUndo();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        Cookie::queue($go['cookie']);
        $this->redirect($go['url']);
    }

    protected function getViewData(): array
    {
        $available = Releases::available();
        $latest = Releases::latest();

        return [
            'hero' => $this->hero($available, $latest),
            'kind' => Releases::oneClick() ? 'zip' : Releases::kind(), 'newImage' => Releases::wantsNewImage(), 'current' => Releases::current(), 'latest' => $latest, 'available' => $available,
            'extensions' => $available ? $this->extensions($available['version']) : null,
            'blocker' => $available ? Updater::blocker($available) : null, 'state' => Updater::state(),
        ];
    }

    /**
     * What the installed extensions do on that version. From what's known here: nobody is asked.
     *
     * @return array{keep: list<string>, stop: list<array{name: string, needs: string, version: ?string}>, start: list<string>, off: list<string>}|null null without extensions
     */
    private function extensions(string $version): ?array
    {
        $manager = app(ExtensionManager::class);
        $packages = array_column(($set = Sets::current()) === null ? [] : Sets::extensions($set), 'package', 'id');
        $out = ['keep' => [], 'stop' => [], 'start' => [], 'off' => []];
        foreach ($manager->all() as $id => $ext) {
            $on = in_array($id, $manager->enabledIds(), true);
            $fits = ExtensionManager::fits($ext->requires, $version);
            if ($on && ! $fits) {
                $out['stop'][] = ['name' => $ext->name, 'needs' => $ext->requires, 'version' => isset($packages[$id]) ? app(Catalog::class)->versionFor($packages[$id], $version) : null];
            } elseif ($on) {
                $out['keep'][] = $ext->name;
            } else {
                $out[$fits && $manager->incompatibility($ext) !== null ? 'start' : 'off'][] = $ext->name;
            }
        }

        return $manager->all() === [] ? null : $out;
    }

    /**
     * @param  array<string, mixed>|null  $available
     * @param  array<string, mixed>|null  $latest
     */
    private function hero(?array $available, ?array $latest): Hero
    {
        $current = Releases::current() === 'development' ? 'a development copy' : Releases::current();
        $security = (bool) ($available['security'] ?? false);
        // What an update from this page does. A copy from source is updated by hand, and so is Docker when it runs the image's own code.
        $rings = Releases::oneClick() ? [
            ['icon' => 'shield-check', 'c' => 'ok', 't' => 'only signed releases'],
            ['icon' => 'circle-stack', 'c' => 'ok', 't' => 'backed up first'],
            ['icon' => 'arrow-uturn-left', 'c' => 'ok', 't' => 'can be undone'],
        ] : (Releases::kind() === 'composer' ? (config('forumwright.backup_before_update') ? [['icon' => 'circle-stack', 'c' => 'ok', 't' => 'backed up first']] : [])
            : [['icon' => 'shield-check', 'c' => 'ok', 't' => 'only signed releases']]);

        return match (true) {
            $available !== null => new Hero($security ? 'needs' : 'site', 'arrow-path', 'Forumwright '.$available['version'].' is ready',
                ($security ? 'It fixes a security problem.' : 'See what’s new below.').' You have '.$current.'.', $security ? ['wait', 'Security update'] : ['wait', 'Update available'], $rings),
            $latest === null => new Hero('idle', 'arrow-path', 'Is there a newer version?', 'You have '.$current.'. We couldn’t get the newest version’s number yet.', ['off', 'Not known yet'], $rings),
            default => new Hero('good', 'arrow-path', 'You’re up to date', 'You have '.$current.'. That’s the newest.', ['ok', 'Up to date'], $rings),
        };
    }
}
