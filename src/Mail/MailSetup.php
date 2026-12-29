<?php

namespace Forumwright\Mail;

use Forumwright\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * How this site sends email: what the admin picked (kept in the settings, its password encrypted), or else what the
 * server's .env says. Every service but Mailwright goes over SMTP, so one test can show every step for all of them.
 *
 * @phpstan-type Setup array{service: string, host: string, port: int, username: string, secret: string, from_address: string, from_name: string, region: string, selector: string}
 */
final class MailSetup
{
    public const KEY = 'mail.setup';

    /** key => [name, letter, colour, letter colour, what it says on the card] */
    public const SERVICES = [
        'smtp' => ['Any mailbox (SMTP)', '@', '#334155', '#fff', 'Your web host’s mail, or any other'],
        'postmark' => ['Postmark', 'P', '#ffde00', '#1a1300', 'Bounce reports'],
        'mailgun' => ['Mailgun', 'M', '#c4122f', '#fff', 'Bounce reports'],
        'ses' => ['Amazon SES', 'S', '#ff9900', '#1a1300', 'Bounce reports'],
        'mailwright' => ['Mailwright', 'W', '#2b59c3', '#fff', 'Bounce reports'],
        'log' => ['Not yet', '–', '#64748b', '#fff', 'Emails go to a log file, nobody gets them'],
    ];

    public const MAILGUN_HOSTS = ['us' => 'smtp.mailgun.org', 'eu' => 'smtp.eu.mailgun.org'];

    public const SES_REGIONS = ['us-east-1', 'us-east-2', 'us-west-1', 'us-west-2', 'ca-central-1', 'sa-east-1', 'eu-west-1', 'eu-west-2', 'eu-west-3', 'eu-central-1', 'eu-central-2', 'eu-north-1', 'eu-south-1',
        'ap-south-1', 'ap-southeast-1', 'ap-southeast-2', 'ap-southeast-3', 'ap-northeast-1', 'ap-northeast-2', 'ap-northeast-3', 'me-south-1', 'il-central-1', 'af-south-1'];

    private const EMPTY = ['service' => 'log', 'host' => '', 'port' => 587, 'username' => '', 'secret' => '', 'from_address' => '', 'from_name' => '', 'region' => '', 'selector' => ''];

    public function __construct(private readonly Settings $settings) {}

    /** The admin picked a service here (it then wins over .env). */
    public function chosen(): bool
    {
        return is_array($this->settings->get(self::KEY));
    }

    /**
     * The setup in use, its secret still encrypted when it came from the settings.
     *
     * @return Setup
     */
    public function current(): array
    {
        $saved = $this->settings->get(self::KEY);

        $setup = is_array($saved) ? $this->shape($saved) : $this->fromEnv();
        $setup['from_name'] = $setup['from_name'] ?: SiteName::now();
        $selector = $this->settings->get('mail.selector');

        return is_string($selector) && $selector !== '' ? ['selector' => $selector] + $setup : $setup;
    }

    /**
     * The setup in use, ready to connect with.
     *
     * @return Setup
     */
    public function open(): array
    {
        $setup = $this->current();
        if ($this->chosen() && $setup['secret'] !== '') {
            try {
                $setup['secret'] = Crypt::decryptString($setup['secret']);
            } catch (DecryptException) {
                throw new TransportException('The saved email password can’t be read: this site’s APP_KEY has changed since. Enter it again in Admin → Email.');
            }
        }

        return $setup;
    }

    /** @return 'log'|'array'|'real' where mail goes: nowhere, a test's memory, or out */
    public function goes(): string
    {
        if ($this->chosen()) {
            return $this->current()['service'] === 'log' ? 'log' : 'real';
        }
        $mailer = (string) config('mail.default');

        return in_array($mailer, ['log', 'array'], true) ? $mailer : 'real';
    }

    /** @param Setup $setup with the password as typed */
    public function save(array $setup): void
    {
        $setup['secret'] = $setup['secret'] === '' ? '' : Crypt::encryptString($setup['secret']);
        if ($setup['from_address'] !== $this->current()['from_address']) {
            $this->settings->forget('mail.selector'); // another domain, another key
        }
        $this->settings->set(self::KEY, ['selector' => ''] + self::unnamed($setup, SiteName::now()));
        $this->settings->forget('mail.failing');
        $this->settings->forget(Delivery::REST);
        $this->settings->forget(Delivery::AWAY);
        $this->settings->forget('mail.tested_at');
        $this->settings->forget('mail.inbox');
        app('mail.manager')->forgetMailers();
    }

    /**
     * The form suggests the site's name for the sender. Whoever leaves it there didn't choose one: it's kept as none, and goes
     * along when the site gets another name.
     *
     * @param  array<string, mixed>  $setup
     * @return array<string, mixed>
     */
    public static function unnamed(array $setup, string $site): array
    {
        return trim((string) ($setup['from_name'] ?? '')) === $site ? ['from_name' => ''] + $setup : $setup;
    }

    /** Just before the site gets another name: what was saved with this one, before unnamed() was there, goes along too. */
    public function beforeRename(): void
    {
        $saved = $this->settings->get(self::KEY);
        if (is_array($saved) && ($new = self::unnamed($saved, SiteName::now())) !== $saved) {
            $this->settings->set(self::KEY, $new);
        }
    }

    /** The sender's name in .env (MAIL_FROM_NAME), or the site's when it only repeats what the site was installed as. */
    public function envSender(): string
    {
        $name = trim((string) config('mail.from.name'));

        return in_array($name, ['', SiteName::given(), 'Laravel', 'Example'], true) ? SiteName::now() : $name;
    }

    /** Back to what .env says. */
    public function forget(): void
    {
        foreach ([self::KEY, 'mail.failing', Delivery::REST, Delivery::AWAY, 'mail.tested_at', 'mail.inbox', 'mail.selector'] as $key) {
            $this->settings->forget($key);
        }
        app('mail.manager')->forgetMailers();
    }

    /** The .env has a way to send, whether or not the admin picked another. */
    public function envSends(): bool
    {
        return ! in_array((string) config('mail.default'), ['log', 'array', ''], true);
    }

    /**
     * What the form asked for, made whole: the server and port each service uses.
     *
     * @param  array<string, mixed>  $d
     * @return Setup
     */
    public function shape(array $d): array
    {
        $s = array_merge(self::EMPTY, array_intersect_key(array_filter($d, fn ($v) => $v !== null), self::EMPTY));
        foreach (['service', 'host', 'username', 'secret', 'from_address', 'from_name', 'region', 'selector'] as $k) {
            $s[$k] = trim((string) $s[$k]);
        }
        $s['service'] = array_key_exists($s['service'], self::SERVICES) ? $s['service'] : 'log';
        $s['port'] = (int) $s['port'] ?: 587;
        if ($s['service'] === 'postmark') {
            $s['host'] = 'smtp.postmarkapp.com';
            $s['username'] = ''; // Postmark's token is both the username and the password
        } elseif ($s['service'] === 'mailgun') {
            $s['region'] = $s['region'] === 'eu' ? 'eu' : 'us';
            $s['host'] = self::MAILGUN_HOSTS[$s['region']];
        } elseif ($s['service'] === 'ses') {
            $s['region'] = in_array($s['region'], self::SES_REGIONS, true) ? $s['region'] : 'us-east-1';
            $s['host'] = 'email-smtp.'.$s['region'].'.amazonaws.com';
        } elseif ($s['service'] === 'mailwright') {
            $s['host'] = rtrim($s['host'], '/');
        }

        return $s;
    }

    /** @param Setup $setup */
    public function transport(array $setup, int $timeout = 20): TransportInterface
    {
        if ($setup['service'] === 'mailwright') {
            return new MailwrightTransport($setup['host'], $setup['secret']);
        }
        $user = $setup['service'] === 'postmark' ? $setup['secret'] : $setup['username'];
        $transport = new EsmtpTransport($setup['host'], $setup['port'], $setup['port'] === 465 ?: null);
        if ($user !== '') {
            $transport->setUsername($user)->setPassword($setup['secret']);
            // A password never crosses the network readable. A mail server on this same machine is fine without.
            $transport->setRequireTls(! in_array($setup['host'], ['localhost', '127.0.0.1', '::1'], true));
        }
        $domain = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (is_string($domain) && $domain !== '') {
            $transport->setLocalDomain($domain);
        }
        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout($timeout);
        }

        return $transport;
    }

    /** The name people know the service by, wherever it was set. */
    public function name(): string
    {
        $setup = $this->current();
        if ($setup['service'] === 'smtp' && ! $this->chosen() && $setup['host'] === '') {
            return Str::headline((string) config('mail.default')); // resend, sendmail… set in .env
        }

        return self::SERVICES[$setup['service']][0];
    }

    /** The secret address the service reports bounces to. */
    public function reportUrl(string $service): string
    {
        $token = $this->settings->get('mail.report_token');
        if (! is_string($token) || $token === '') {
            $token = Str::random(40);
            $this->settings->set('mail.report_token', $token);
        }

        return route('forumwright.mail.reports', ['service' => $service, 'token' => $token]);
    }

    /** @return Setup */
    private function fromEnv(): array
    {
        $name = (string) config('mail.default');
        $c = (array) config('mail.mailers.'.$name);
        $from = ['from_address' => (string) config('mail.from.address'), 'from_name' => $this->envSender()];
        if ($name === 'mailwright') {
            return $this->shape(['service' => 'mailwright', 'host' => (string) ($c['endpoint'] ?? ''), 'secret' => (string) ($c['key'] ?? '')] + $from);
        }
        if (($c['transport'] ?? '') !== 'smtp') {
            return $this->shape(['service' => in_array($name, ['log', 'array', ''], true) ? 'log' : (array_key_exists($name, self::SERVICES) ? $name : 'smtp')] + $from);
        }
        $host = (string) ($c['host'] ?? '');
        $service = match (true) {
            str_ends_with($host, 'postmarkapp.com') => 'postmark',
            str_ends_with($host, 'mailgun.org') => 'mailgun',
            str_starts_with($host, 'email-smtp.') && str_ends_with($host, '.amazonaws.com') => 'ses',
            default => 'smtp',
        };

        return $this->shape(['service' => $service, 'host' => $host, 'port' => (int) ($c['port'] ?? 587), 'username' => (string) ($c['username'] ?? ''), 'secret' => (string) ($c['password'] ?? ''),
            'region' => $service === 'ses' ? (explode('.', $host)[1] ?? '') : ($host === self::MAILGUN_HOSTS['eu'] ? 'eu' : '')] + $from);
    }
}
