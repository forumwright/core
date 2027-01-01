<?php

namespace Forumwright\Admin\Pages;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Mail\BounceReports;
use Forumwright\Mail\Delivery;
use Forumwright\Mail\InboxCheck;
use Forumwright\Mail\MailSetup;
use Forumwright\Mail\MailTest;
use Forumwright\Mail\Owed;
use Forumwright\Mail\SiteName;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Email: pick what sends it, see a test go step by step, check the domain, and then what went out, what came back
 * and whose address stopped working.
 *
 * @phpstan-import-type Setup from MailSetup
 */
final class Email extends Page
{
    use ChangesTheSite;

    protected string $view = 'forumwright::admin.email';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $navigationLabel = 'Email';

    protected static ?string $title = 'Email';

    protected static ?string $slug = 'email';

    protected static ?int $navigationSort = 91;

    public string $service = 'smtp';

    public string $host = '';

    public string $port = '587';

    public string $username = '';

    /** Only ever what was just typed: the saved one never leaves the server. */
    public string $secret = '';

    public string $fromAddress = '';

    public string $fromName = '';

    public string $region = '';

    public string $selector = '';

    /** The setup screen is open, though email already works (or a test just passed). */
    public bool $changing = false;

    /** @var list<array{ok: bool, title: string, text: string}> */
    #[Locked]
    public array $steps = [];

    public int $show = 8;

    public function mount(): void
    {
        $this->fillForm();
    }

    public function pick(string $service): void
    {
        $this->ownerOnly();
        if (! array_key_exists($service, MailSetup::SERVICES)) {
            return;
        }
        $this->resetErrorBag();
        $this->steps = [];
        $now = app(MailSetup::class)->current();
        $this->secret = '';
        $this->service = $service;
        $same = $now['service'] === $service;
        $this->host = $same ? $now['host'] : '';
        $this->port = (string) ($same ? $now['port'] : 587);
        $this->username = $same ? $now['username'] : '';
        $this->region = $same ? $now['region'] : '';
        $this->selector = $same ? $now['selector'] : '';
    }

    public function saveSetup(): void
    {
        $this->ownerOnly();
        $setup = $this->typed();
        if ($setup['service'] !== 'log' && ($missing = MailTest::missing($setup))) {
            $this->addError('setup', $missing);

            return;
        }
        $this->resetErrorBag();
        $this->store($setup);
        $this->changing = false;
        $this->fillForm();
        Notification::make()->title($setup['service'] === 'log' ? 'Saved. Emails go to a log file for now.' : 'Saved. Now send yourself a test.')->success()->send();
    }

    /** Tries what's in the form, before it replaces anything. It's saved only when it works. Only the owner has a form. */
    public function sendTest(): void
    {
        if ($this->hurried()) {
            return;
        }
        $mail = app(MailSetup::class);
        $typing = $this->isOwner() && $this->onSetup();
        $setup = $typing ? $this->typed() : $this->saved();
        if ($setup === null || $setup['service'] === 'log') {
            $this->addError('setup', 'Pick a service first.');

            return;
        }
        $this->resetErrorBag();
        $this->steps = app(MailTest::class)->run($mail, $setup, $this->me()->email, (string) app(Settings::class)->get('site.name', config('app.name')));
        if (! MailTest::passed($this->steps)) {
            return;
        }
        if ($typing) {
            $this->changing = true; // stay here to show how it went; "Check your domain" goes on
            $this->store($setup);
            $steps = $this->steps;
            $this->fillForm();
            $this->steps = $steps;
        }
        app(Settings::class)->set('mail.tested_at', now()->toIso8601String());
        app(Delivery::class)->worked();
    }

    public function change(): void
    {
        $this->ownerOnly();
        $this->fillForm();
        $this->changing = true;
    }

    public function cancelChange(): void
    {
        $this->fillForm();
        $this->changing = false;
    }

    /** The third step: the setup screen closes and the domain is looked up. */
    public function checkDomain(): void
    {
        $this->changing = false;
        $this->steps = [];
        $this->checkInbox();
    }

    public function checkInbox(): void
    {
        $setup = $this->saved();
        if ($setup === null || $this->hurried()) {
            return;
        }
        app(Settings::class)->set('mail.inbox', app(InboxCheck::class)->run($setup) + ['at' => now()->toIso8601String()]);
    }

    /** The name of the DKIM key, which only the mail service knows. */
    public function saveSelector(): void
    {
        $this->ownerOnly();
        $name = strtolower(trim($this->selector));
        $name = str_contains($name, '._domainkey') ? strstr($name, '._domainkey', true) : $name;
        if ($name !== '' && ! preg_match('/^[a-z0-9]([a-z0-9._-]{0,61}[a-z0-9])?$/', (string) $name)) {
            $this->addError('selector', 'Letters, digits, dots and dashes only.');

            return;
        }
        $setup = $this->saved();
        if ($setup !== null) {
            $this->selector = (string) $name;
            app(Settings::class)->set('mail.selector', $this->selector);
            $this->checkInbox();
        }
    }

    public function turnOnReports(): void
    {
        $this->ownerOnly();
        if ($this->saved() === null || $this->hurried()) {
            return;
        }
        $problem = app(BounceReports::class)->turnOn();
        $problem === null
            ? Notification::make()->title('Bounce reports are on.')->success()->send()
            : Notification::make()->title('That didn’t work')->body($problem)->danger()->persistent()->send();
    }

    public function emailAgain(int $id): void
    {
        $user = User::query()->whereNotNull('email_problem')->find($id);
        if ($user === null) {
            return;
        }
        app(Delivery::class)->tryAgain($user);
        $reports = app(BounceReports::class);
        $held = ! $reports->release($user->email);
        app(AuditLog::class)->record($this->me(), 'member.email_again', 'user', $user->id);
        Notification::make()->title('We’ll email '.$user->display_name.' again.')->body($held ? $reports->stillHeld($user->email) : null)->success()->send();
    }

    public function showMore(): void
    {
        $this->show = min($this->show + 20, 500);
    }

    /** Back to what the server's own .env says. */
    public function useServerSettings(): void
    {
        $this->ownerOnly();
        app(MailSetup::class)->forget();
        app(AuditLog::class)->record($this->me(), 'mail.server_settings');
        $this->changing = false;
        $this->fillForm();
        Notification::make()->title('Using the server’s own settings again.')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $mail = app(MailSetup::class);
        $settings = app(Settings::class);
        $setup = $mail->current();
        $onSetup = $this->onSetup();
        $data = [
            'me' => $this->me(), 'isOwner' => $this->isOwner(), 'services' => MailSetup::SERVICES, 'regions' => MailSetup::SES_REGIONS, 'onSetup' => $onSetup, 'setup' => $setup,
            'works' => $mail->goes() === 'real' && (! $mail->chosen() || $settings->get('mail.tested_at') !== null), 'goes' => $mail->goes(), 'chosen' => $mail->chosen(),
            'envSends' => $mail->envSends(), 'keeps' => $this->keepsSecret(), 'passed' => MailTest::passed($this->steps), 'failing' => is_array($settings->get('mail.failing')) ? $settings->get('mail.failing') : null, 'rest' => app(Owed::class)->state(),
        ];
        if ($onSetup) {
            return $data + ['hero' => $this->setupHero($data['works'], $data['passed'], $data['goes'] === 'real')];
        }
        $stopped = User::query()->whereNotNull('email_problem')->whereNull('anonymized_at');
        $reports = app(BounceReports::class);

        $sum = app(Delivery::class)->summary();

        return $data + [
            'hero' => $this->hero($setup, $sum, $data['failing'] !== null || $data['rest'] !== null), 'sum' => $sum, 'name' => $mail->name(), 'inbox' => $settings->get('mail.inbox'),
            'stoppedCount' => (clone $stopped)->count(), 'stopped' => $stopped->orderByDesc('email_problem_at')->orderByDesc('id')->limit($this->show)->get(),
            'reportsOn' => $reports->on($setup['service']), 'canReport' => in_array($setup['service'], BounceReports::POSSIBLE, true),
            'automatic' => in_array($setup['service'], BounceReports::AUTOMATIC, true),
            'reportUrl' => $this->isOwner() && in_array($setup['service'], ['mailgun', 'ses'], true) && ! $reports->on($setup['service']) ? $mail->reportUrl($setup['service']) : null,
        ];
    }

    private function onSetup(): bool
    {
        $mail = app(MailSetup::class);

        return ($this->changing && $this->isOwner()) || $mail->goes() !== 'real' || ($mail->chosen() && app(Settings::class)->get('mail.tested_at') === null);
    }

    private function fillForm(): void
    {
        if (! $this->isOwner()) {
            return;
        }
        $now = app(MailSetup::class)->current();
        $this->service = $now['service'] === 'log' && ! app(MailSetup::class)->chosen() ? 'smtp' : $now['service'];
        $this->host = $now['service'] === 'log' ? '' : $now['host'];
        $this->port = (string) $now['port'];
        $this->username = $now['username'];
        $this->region = $now['region'];
        $this->selector = $now['selector'];
        $this->secret = '';
        $this->steps = [];
        $placeholder = in_array($now['from_address'], ['', 'hello@example.com'], true);
        $this->fromAddress = $placeholder ? '' : $now['from_address'];
        $this->fromName = $placeholder ? SiteName::now() : $now['from_name'];
    }

    /**
     * What's in the form. An empty password means "keep the saved one", but only for the same server and
     * username: a saved password is never sent somewhere new.
     *
     * @return Setup
     */
    private function typed(): array
    {
        $secret = $this->secret;
        if ($secret === '' && $this->keepsSecret()) {
            $secret = $this->saved()['secret'] ?? '';
        }

        return app(MailSetup::class)->shape(['service' => $this->service, 'host' => $this->host, 'port' => (int) $this->port, 'username' => $this->username, 'secret' => $secret,
            'from_address' => $this->fromAddress, 'from_name' => str_replace(["\r", "\n"], ' ', mb_substr($this->fromName, 0, 120)), 'region' => $this->region, 'selector' => $this->selector]);
    }

    private function keepsSecret(): bool
    {
        $mail = app(MailSetup::class);
        $now = $mail->current();
        $typed = $mail->shape(['service' => $this->service, 'host' => $this->host, 'port' => (int) $this->port, 'username' => $this->username, 'region' => $this->region]);

        // Another port on the same host can be another program: the saved password stays with the one it was typed for.
        return $now['secret'] !== '' && $now['service'] === $typed['service'] && $now['host'] === $typed['host'] && $now['port'] === $typed['port'] && $now['username'] === $typed['username'];
    }

    /** @return Setup|null */
    private function saved(): ?array
    {
        try {
            return app(MailSetup::class)->open();
        } catch (TransportException $e) {
            $this->addError('setup', $e->getMessage());
            Notification::make()->title('Enter the password again')->body($e->getMessage())->danger()->persistent()->send();

            return null;
        }
    }

    /** @param Setup $setup */
    private function store(array $setup): void
    {
        app(MailSetup::class)->save($setup);
        app(AuditLog::class)->record($this->me(), 'mail.setup', details: ['service' => $setup['service'], 'server' => $setup['host'], 'from' => $setup['from_address']]);
    }

    /** Tests and lookups reach other servers: a few a minute is plenty. */
    private function hurried(): bool
    {
        $key = 'mail-setup:'.$this->me()->id;
        if (RateLimiter::tooManyAttempts($key, 12)) {
            Notification::make()->title('One moment')->body('Try again in '.RateLimiter::availableIn($key).' seconds.')->warning()->send();

            return true;
        }
        RateLimiter::hit($key, 60);

        return false;
    }

    /**
     * Whoever changes the server reads every password email that goes through it, the owner's too. So other admins see
     * this page, test and check, and only the owner changes how email is sent. Checked in every action: Livewire can
     * call them without the button.
     */
    private function ownerOnly(): void
    {
        abort_unless($this->isOwner(), 403);
    }

    private function isOwner(): bool
    {
        return BackupsAdmin::isOwner($this->me());
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }

    private function setupHero(bool $works, bool $passed, bool $saved): Hero
    {
        [$title, $line] = match (true) {
            $passed => ['It works', 'One step left: check that your emails reach the inbox.'],
            $works => ['Change how email is sent', 'Nothing changes until the new settings pass a test, or you save them.'],
            $saved => ['Send yourself a test', 'It’s saved. A test shows whether emails really leave.'],
            default => ['Nobody gets your emails yet', 'Sign-up links and password resets go to a log file on your server.'],
        };

        return new Hero($passed || $works ? 'good' : 'needs', 'envelope', $title, $line,
            $passed || $works ? ['ok', 'Working'] : ['wait', $saved ? 'Not tested' : 'Not set up'],
            // Which of the three is next: pick, test, check.
            Hero::steps(['pick a service', 'send a test', 'check your domain'], $passed ? 3 : ($saved && ! $this->changing ? 2 : 1)), true);
    }

    /**
     * @param  array<string, mixed>  $setup
     * @param  array<string, mixed>  $sum
     */
    private function hero(array $setup, array $sum, bool $failing): Hero
    {
        $from = $setup['from_name'] !== '' ? $setup['from_name'].', '.$setup['from_address'] : $setup['from_address'];
        $tellsSpam = $sum['spam'] > 0 || in_array($setup['service'], ['postmark', 'mailgun', 'ses'], true);

        return new Hero($failing ? 'needs' : 'good', 'envelope', $failing ? 'Emails aren’t leaving' : 'Email is working', new HtmlString('From <bdi>'.e($from).'</bdi>'),
            $failing ? ['wait', 'Needs a look'] : ['ok', 'Working'], [
                ['v' => Hero::short($sum['sent']), 't' => 'sent in 30 days'],
                ['v' => Hero::short($sum['bounced']), 't' => 'bounced'] + ($sum['bounced'] > 0 ? ['c' => 'wait'] : []),
                $tellsSpam ? ['v' => Hero::short($sum['spam']), 't' => 'marked as spam'] + ($sum['spam'] > 0 ? ['c' => 'wait'] : []) : ['v' => '–', 'c' => 'off', 't' => 'spam marks aren’t reported'],
            ]);
    }
}
