<?php

namespace Forumwright\Admin;

use Filament\Notifications\Notification;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Pages\BackupsAdmin;
use Forumwright\Mail\Inbound\CannotCollect;
use Forumwright\Mail\Inbound\Collector;
use Forumwright\Mail\Inbound\ImapSource;
use Forumwright\Mail\Inbound\MailIn;
use Forumwright\Mail\Inbound\MailwrightSource;
use Forumwright\Mail\MailSetup;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Support\Pro;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;
use Throwable;

/** Admin → Email, "By email": how replies get back here, whether they do, and the two switches. */
final class ByEmail extends Component
{
    public bool $editing = false;

    public bool $editingStart = false;

    public string $source = 'imap';

    public string $address = '';

    public string $host = '';

    public string $port = '993';

    public string $username = '';

    /** Only ever what was just typed. */
    public string $secret = '';

    public string $startAddress = '';

    public string $startDomain = '';

    public string $startTag = '';

    /** Part of the Email page, and only for as long as you may open that. */
    public function boot(): void
    {
        abort_unless(app(AccessResolver::class)->can($this->me(), 'settings.manage'), 403);
    }

    public function edit(): void
    {
        $this->ownerOnly();
        $in = app(MailIn::class)->current();
        $sends = app(MailSetup::class)->current();
        $new = $in['source'] === '';
        $this->source = $new ? (array_key_exists($sends['service'], MailIn::SOURCES) ? $sends['service'] : 'imap') : $in['source'];
        $this->address = $in['address'];
        $this->host = $new && $sends['service'] === 'mailwright' ? $sends['host'] : $in['host'];
        $this->port = (string) $in['port'];
        $this->username = $in['username'];
        $this->secret = '';
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->editing = $this->editingStart = false;
        $this->secret = '';
        $this->resetErrorBag();
    }

    /** Tried before it's kept: a mailbox we can't open is never saved. */
    public function save(): void
    {
        $this->ownerOnly();
        if ($this->hurried()) {
            return;
        }
        $this->resetErrorBag();
        $setup = app(MailIn::class);
        $before = $setup->current();
        $address = Str::lower(trim($this->address));
        $host = $this->source === 'mailwright' ? rtrim(trim($this->host), '/') : Str::lower(trim($this->host));
        $problem = match (true) {
            ! array_key_exists($this->source, MailIn::SOURCES) => 'Pick where replies arrive.',
            filter_var($address, FILTER_VALIDATE_EMAIL) === false || str_contains($address, '+') => 'Enter the address replies go to, like reply@yourforum.com. Leave out any plus sign: we add it.',
            $address === Str::lower($before['start_address']) => 'New discussions already go to that address. Replies need one of their own.',
            $this->source === 'imap' && ($host === '' || trim($this->username) === '') => 'Fill in the server and the username of the mailbox.',
            $this->source === 'mailwright' && ! preg_match('#^https?://[^/\s]+$#i', $host) => 'Enter your Mailwright’s address, like https://mail.example.com.',
            default => null,
        };
        // A saved password never goes to another server, another port of it or another mailbox.
        $same = $before['source'] === $this->source && $before['host'] === $host && $before['port'] === ((int) $this->port ?: 993) && $before['username'] === trim($this->username);
        $secret = $this->secret !== '' ? $this->secret : ($same ? $this->savedSecret() : '');
        if ($problem === null && $secret === '' && $this->source === 'mailwright') {
            $sends = $this->sending();
            $secret = $sends !== null && $sends['service'] === 'mailwright' && $sends['host'] === $host ? $sends['secret'] : '';
        }
        if ($problem === null && $secret === '' && in_array($this->source, MailIn::COLLECTED, true)) {
            $problem = $this->source === 'imap' ? 'Enter the mailbox’s password.' : 'Enter a Mailwright key that may read incoming mail.';
        }
        if ($problem !== null) {
            $this->addError('in', $problem);

            return;
        }
        $first = $before['source'] === '';
        $setup->save(['source' => $this->source, 'address' => $address, 'host' => $host, 'port' => (int) $this->port ?: 993, 'username' => trim($this->username), 'secret' => $secret, 'reply' => $first || $before['reply']]
            + ($same ? [] : ['server' => '', 'methods' => '', 'hops' => 0]));
        try {
            if ($this->source === 'imap') {
                app(ImapSource::class)->begin();
            } elseif ($this->source === 'mailwright') {
                app(MailwrightSource::class)->waiting(1);
                app(MailwrightSource::class)->listen();
            }
        } catch (CannotCollect $e) {
            $setup->restore($before);
            $this->addError('in', $e->getMessage());

            return;
        }
        if ($this->source !== 'imap') {
            app(ImapSource::class)->forget();
        }
        if (! $same) {
            $setup->forgetStuck();
        }
        $setup->forgetTest();
        $setup->looked(null);
        app(AuditLog::class)->record($this->me(), 'mail.in', details: ['from' => $this->source, 'server' => $host, 'address' => $address]);
        $this->cancel();
        $this->test();
    }

    /** Postmark lets us do it all with the key we send with. */
    public function connectPostmark(): void
    {
        $this->ownerOnly();
        $sends = $this->sending();
        if ($sends === null || $sends['service'] !== 'postmark' || $this->hurried()) {
            return;
        }
        $setup = app(MailIn::class);
        $url = $setup->url('postmark');
        if (! str_starts_with($url, 'https://')) {
            $this->addError('in', 'Your site needs an https:// address first: Postmark only hands mail to secure ones.');

            return;
        }
        try {
            $api = Http::withHeaders(['X-Postmark-Server-Token' => $sends['secret']])->acceptJson()->timeout(15)->throw();
            $server = $api->get('https://api.postmarkapp.com/server');
            $hook = (string) $server->json('InboundHookUrl');
            $address = Str::lower((string) $server->json('InboundAddress'));
            if ($hook !== '' && $hook !== $url) {
                $this->addError('in', 'This Postmark server already hands its incoming mail to '.Str::limit($hook, 80).'. We left that alone. Use another Postmark server, or clear that address there first.');

                return;
            }
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                $this->addError('in', 'Postmark didn’t tell us this server’s incoming address. Copy it from Postmark, under Default Inbound Stream → Settings.');

                return;
            }
            $api->put('https://api.postmarkapp.com/server', ['InboundHookUrl' => $url]);
        } catch (RequestException $e) {
            $this->addError('in', 'Postmark said no (HTTP '.$e->response->status().').');

            return;
        } catch (ConnectionException) {
            $this->addError('in', 'Postmark didn’t answer. Try again in a moment.');

            return;
        }
        $this->address = $address;
        $this->save();
    }

    public function test(): void
    {
        $this->ownerOnly();
        $setup = app(MailIn::class);
        if ($setup->current()['source'] === '' || $this->hurried()) {
            return;
        }
        try {
            $setup->sendTest();
        } catch (Throwable $e) {
            $setup->forgetTest();
            Notification::make()->title('The test couldn’t be sent')->body(Str::limit($e->getMessage(), 300))->danger()->persistent()->send();
        }
    }

    /** While a test is on its way the card asks every few seconds: look now, not at the next minute. */
    public function look(): void
    {
        $test = app(MailIn::class)->test();
        if ($this->isOwner() && $test !== null && $test['arrived'] === null && $test['at'] > time() - 600 && RateLimiter::attempt('mail-in-look', 1, fn () => true, 8)) {
            app(Collector::class)->run();
        }
    }

    public function replies(bool $on): void
    {
        $this->ownerOnly();
        app(MailIn::class)->save(['reply' => $on]);
        app(AuditLog::class)->record($this->me(), $on ? 'mail.replies_on' : 'mail.replies_off');
    }

    public function editStart(): void
    {
        $this->ownerOnly();
        $in = app(MailIn::class)->current();
        $this->startAddress = $in['start_address'];
        $this->startDomain = $in['start_domain'];
        $this->startTag = $in['start_tag'] === 0 ? '' : (string) $in['start_tag'];
        $this->resetErrorBag();
        $this->editingStart = true;
    }

    public function starts(bool $on): void
    {
        $this->ownerOnly();
        abort_unless($this->pro(), 403);
        $in = app(MailIn::class)->current();
        if ($on && ($in['start_address'] === '' || Tag::query()->find($in['start_tag']) === null)) {
            $this->editStart();

            return;
        }
        app(MailIn::class)->save(['start' => $on]);
        app(AuditLog::class)->record($this->me(), $on ? 'mail.starts_on' : 'mail.starts_off');
    }

    public function saveStart(): void
    {
        $this->ownerOnly();
        abort_unless($this->pro(), 403);
        $this->resetErrorBag();
        $address = Str::lower(trim($this->startAddress));
        $domain = Str::lower(trim($this->startDomain, " \t@"));
        $problem = match (true) {
            filter_var($address, FILTER_VALIDATE_EMAIL) === false || str_contains($address, '+') => 'Enter the community’s address, like post@yourforum.com.',
            $address === app(MailIn::class)->current()['address'] => 'Replies already go to that address. New discussions need one of their own.',
            $domain !== '' && ! filter_var('a@'.$domain, FILTER_VALIDATE_EMAIL) => 'That isn’t a domain. It looks like post.yourforum.com.',
            Tag::query()->find((int) $this->startTag) === null => 'Pick the tag these discussions go to.',
            default => null,
        };
        if ($problem !== null) {
            $this->addError('start', $problem);

            return;
        }
        app(MailIn::class)->save(['start' => true, 'start_address' => $address, 'start_domain' => $domain, 'start_tag' => (int) $this->startTag]);
        app(AuditLog::class)->record($this->me(), 'mail.starts', details: ['address' => $address, 'domain' => $domain]);
        $this->cancel();
    }

    public function render(): View
    {
        $setup = app(MailIn::class);
        $in = $setup->current();
        $test = $setup->test();
        $since = now()->subDays(30);
        $n = DB::table('mail_received')->where('created_at', '>=', $since)->whereIn('outcome', ['posted', 'started'])->groupBy('outcome')->selectRaw('outcome, COUNT(*) AS n')->pluck('n', 'outcome');
        $sends = app(MailSetup::class)->current();

        return view('forumwright::admin.by-email', [
            'in' => $in, 'isOwner' => $this->isOwner(), 'pro' => $this->pro(), 'sources' => MailIn::SOURCES, 'sendsWith' => $sends['service'],
            'replies' => (int) ($n['posted'] ?? 0), 'started' => (int) ($n['started'] ?? 0), 'test' => $test, 'look' => $setup->lastLook(), 'stuck' => count($setup->stuck()),
            'coming' => $test !== null && $test['arrived'] === null && $test['at'] > time() - 600,
            'url' => $this->editing && $this->isOwner() && in_array($this->source, ['postmark', 'mailgun', 'ses'], true) ? $setup->url($this->source) : null,
            'tags' => $this->pro() && ($this->editingStart || $in['start']) ? Tag::query()->orderBy('position')->orderBy('name')->limit(300)->get(['id', 'name', 'slug']) : collect(), 'setup' => $setup,
        ]);
    }

    /** @return array{service: string, host: string, secret: string}|null */
    private function sending(): ?array
    {
        return rescue(fn () => app(MailSetup::class)->open(), null, false);
    }

    private function savedSecret(): string
    {
        return (string) rescue(fn () => app(MailIn::class)->secret(), '', false);
    }

    private function pro(): bool
    {
        return app(Pro::class)->has('post_by_email');
    }

    private function hurried(): bool
    {
        if (RateLimiter::attempt('mail-in-setup:'.$this->me()->id, 10, fn () => true, 60)) {
            return false;
        }
        Notification::make()->title('One moment')->body('Try again in a minute.')->warning()->send();

        return true;
    }

    /** Livewire can call any action without its button, so each one asks. Whoever reads this mailbox can answer as members. */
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
}
