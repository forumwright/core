<?php

namespace Forumwright\Door;

use Filament\Livewire\Notifications;
use Forumwright\Admin\SignIn;
use Forumwright\Livewire\Auth;
use Forumwright\Models\Course;
use Forumwright\Pages\Pages;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * What a closed community still answers to somebody who isn't let in. This list is all there is: an address that isn't
 * on it is closed, whoever made it. DoorTest compares it word for word. Each has the reason why it's open.
 */
final class Openings
{
    /** By the route's name. Those for people with an account still ask for the sign-in themselves. */
    private const ALWAYS = [
        'login' => 'signing in',
        'filament.admin.auth.login' => 'signing in to the admin',
        'filament.admin.auth.logout' => 'signing out of the admin',
        'logout' => 'signing out',
        'forumwright.passkey.ask' => 'signing in with a passkey',
        'forumwright.passkey.sign-in' => 'signing in with a passkey',
        'register' => 'making an account, or reading that nobody can now',
        'password.request' => 'a forgotten password',
        'password.reset' => 'a new password, by the link in the email',
        'forumwright.invite' => 'an invitation to a group: only that there is one, and how to get in',
        'verification.notice' => 'confirming an email address',
        'verification.verify' => 'confirming an email address',
        'verification.send' => 'confirming an email address',
        'forumwright.settings.email' => 'their own address and password',
        'forumwright.settings.email.store' => 'their own address and password',
        'forumwright.settings.email.cancel' => 'their own address and password',
        'forumwright.settings.email.again' => 'their own address and password',
        'forumwright.settings.email.confirm' => 'their own address and password',
        'forumwright.settings.password.store' => 'their own address and password',
        'forumwright.settings.data' => 'their own data: taking it along or erasing it',
        'forumwright.settings.data.export' => 'their own data: taking it along or erasing it',
        'forumwright.settings.data.download' => 'their own data: taking it along or erasing it',
        'forumwright.settings.data.erase' => 'their own data: taking it along or erasing it',
        'forumwright.notifications.stop' => 'no more emails, by the signed link in one',
        'forumwright.notifications.stop.now' => 'no more emails, by the signed link in one',
        'forumwright.unsubscribe.messages' => 'no more emails, by the signed link in one',
        'forumwright.unsubscribe.messages.now' => 'no more emails, by the signed link in one',
        'forumwright.here' => 'answers a connected address only, and asks the door itself: nothing for whoever isn’t let in',
        'forumwright.here.notes' => 'the same',
        'forumwright.here.act' => 'the same',
        'forumwright.here.leave' => 'signing out',
        'forumwright.privacy' => 'the law wants it',
        'forumwright.robots' => 'search engines have to be let in to see that pages are gone',
        'forumwright.sitemap' => 'names the front page only',
        'forumwright.manifest' => 'the site’s name, colors and icon',
        'forumwright.share-image' => 'the site’s name, colors and icon',
        'forumwright.link-preview' => 'the picture on a card for another site’s page, in a lesson the owner opened: nothing from inside, and its address can’t be guessed',
        'forumwright.splash' => 'the site’s name, colors and icon',
        'forumwright.sw' => 'the home screen app’s own script',
        'forumwright.offline' => 'the home screen app’s page without a connection',
        'forumwright.pages.preview' => 'a draft, by the signed link its author gave away',
        'forumwright.fed.site' => 'the name and the key: other servers check with it that a request to delete is ours',
        'forumwright.fed.user' => 'a key and no name: other servers check with it that a request to delete is ours',
        'forumwright.fed.group' => 'a key and no name: other servers check with it that a request to delete is ours',
        'forumwright.fed.inbox' => 'what people elsewhere delete of theirs goes here too; nothing new is taken in',
        'forumwright.fed.inbox.site' => 'what people elsewhere delete of theirs goes here too; nothing new is taken in',
        'forumwright.fed.inbox.user' => 'what people elsewhere delete of theirs goes here too; nothing new is taken in',
        'forumwright.fed.inbox.group' => 'what people elsewhere delete of theirs goes here too; nothing new is taken in',
        'forumwright.mail.reports' => 'the email service calls it; the secret in the address is the proof',
        'forumwright.mail.in' => 'the email service calls it; the secret in the address is the proof',
        'forumwright.restore.again' => 'a one-time token is the proof',
        'forumwright.update.finish' => 'a one-time token is the proof',
        'forumwright.extensions.next' => 'a one-time token is the proof',
    ];

    /** Parts of a page that somebody outside may use. Livewire sends all of them through one address. The last one shows what the admin's sign-in says. */
    private const PARTS = [Auth\Login::class, Auth\Register::class, Auth\ForgotPassword::class, Auth\ResetPassword::class, SignIn::class, Notifications::class];

    /** The health check, and Livewire's own script: neither has a name. */
    private const UNNAMED = '~^(up|livewire-[0-9a-f]+/livewire(\.csp)?(\.min)?\.js(\.map)?)$~';

    /** Those the owner opens one by one: the home page as a shop window, a built page, a course that's sold. */
    public const TICKED = ['forumwright.home', 'forumwright.pages.show', 'forumwright.courses.show', 'forumwright.courses.lesson', 'forumwright.courses.video', 'forumwright.courses.file'];

    /** @var array<string, array{why: string, waiting: bool, owner: string}> */
    private array $more = [];

    /** For Pro and for extensions (Extend\Routes::openWhenClosed). $waiting: also before the opening day. */
    public function add(string $name, string $why, bool $waiting = false, string $owner = 'core'): void
    {
        $this->more[$name] ??= ['why' => $why, 'waiting' => $waiting, 'owner' => $owner];
    }

    /** @var array<string, array{why: string, when: \Closure(Request): bool}> */
    private array $when = [];

    /** One that's open only for something the owner opened: buying the course they let strangers see. Never before the opening day. @param \Closure(Request): bool $when */
    public function addWhen(string $name, string $why, \Closure $when): void
    {
        $this->when[$name] = ['why' => $why, 'when' => $when];
    }

    /** @return list<string> the names of those */
    public function conditional(): array
    {
        return array_keys($this->when);
    }

    /** A course the owner lets strangers see. */
    public static function course(Request $request): bool
    {
        return Course::query()->where('slug', (string) $request->route()?->originalParameter('course'))->where('status', Course::PUBLISHED)->where('open_when_closed', true)->exists();
    }

    /** @return list<string> the reasons extensions gave: the owner reads them beside the switch */
    public function ofExtensions(bool $waiting): array
    {
        return array_values(array_unique(array_map(fn (array $m): string => $m['owner'].': '.$m['why'], array_filter($this->more, fn (array $m): bool => $m['owner'] !== 'core' && (! $waiting || $m['waiting'])))));
    }

    public function has(Route $route, bool $waiting): bool
    {
        $name = $route->getName();
        if ($name === null || str_starts_with($name, 'generated::')) { // Laravel gives them such a name when a site keeps its routes ready
            return preg_match(self::UNNAMED, $route->uri()) === 1;
        }

        return isset(self::ALWAYS[$name]) || (isset($this->more[$name]) && (! $waiting || $this->more[$name]['waiting']));
    }

    /** Whether the owner opened just this one. A lesson then still asks whether it's free to watch. */
    public function ticked(Request $request, bool $waiting): bool
    {
        $name = $request->route()->getName();
        if (isset($this->when[$name])) {
            return ! $waiting && ($this->when[$name]['when'])($request);
        }
        if (! $request->isMethodSafe() || ! in_array($name, self::TICKED, true)) {
            return false;
        }
        $pages = app(Pages::class);
        if ($name === 'forumwright.home') {
            return $pages->window() !== null;
        }
        if ($name === 'forumwright.pages.show') {
            return $pages->open()->whereKey($pages->index()['map'][(string) $request->route('builtPage')] ?? 0)->where('open_when_closed', true)->exists();
        }

        return ! $waiting && self::course($request);
    }

    /**
     * Whether every part this Livewire request is about may be used from outside. What it says about itself is checked by
     * Livewire afterward (the snapshot is signed), so a wrong name gets nobody further.
     */
    public function hasParts(mixed $components): bool
    {
        if (! is_array($components) || $components === []) {
            return false;
        }
        foreach ($components as $c) {
            $snapshot = is_array($c) && is_string($c['snapshot'] ?? null) ? json_decode($c['snapshot'], true) : null;
            $name = $snapshot['memo']['name'] ?? null;
            if (! is_string($name) || ! in_array(app('livewire.factory')->exists($name) ? app('livewire.factory')->resolveComponentClass($name) : null, self::PARTS, true)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, array{why: string, waiting: bool, owner: string}> by name */
    public function all(): array
    {
        return array_map(fn (string $why): array => ['why' => $why, 'waiting' => true, 'owner' => 'core'], self::ALWAYS) + $this->more;
    }
}
