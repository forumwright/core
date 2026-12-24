<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Mail\Delivery;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * How email gets back to us: a mailbox we look in, a service that hands it over, or Mailwright. And whether it does: we
 * write to our own reply address and wait for it to come out here.
 *
 * @phpstan-type In array{source: string, address: string, reply: bool, start: bool, start_address: string, start_tag: int, start_domain: string, host: string, port: int, username: string, secret: string, server: string, methods: string, hops: int}
 */
final class MailIn
{
    public const KEY = 'mail.in';

    /** The ones we look in ourselves, every minute. */
    public const COLLECTED = ['imap', 'mailwright'];

    /** These write what they found about a sender into the email, where a sender can write too. */
    public const HEADERS = ['postmark', 'mailgun'];

    /** source => what it's called */
    public const SOURCES = ['imap' => 'A mailbox (IMAP)', 'postmark' => 'Postmark', 'mailgun' => 'Mailgun', 'ses' => 'Amazon SES', 'mailwright' => 'Mailwright'];

    private const EMPTY = ['source' => '', 'address' => '', 'reply' => false, 'start' => false, 'start_address' => '', 'start_tag' => 0, 'start_domain' => '', 'host' => '', 'port' => 993, 'username' => '', 'secret' => '', 'server' => '', 'methods' => '', 'hops' => 0];

    private const TEST = 'mail.in_test';

    /** The checks header we put on our own test: when it's still the first one, the mail server adds none itself. */
    private const PROBE = 'probe.invalid';

    public function __construct(private readonly Settings $settings) {}

    /** @return In the secret still encrypted */
    public function current(): array
    {
        $saved = $this->settings->get(self::KEY);
        $in = array_merge(self::EMPTY, array_intersect_key(is_array($saved) ? $saved : [], self::EMPTY));
        foreach (['source', 'address', 'start_address', 'start_domain', 'host', 'username', 'secret', 'server', 'methods'] as $k) {
            $in[$k] = trim((string) $in[$k]);
        }
        if ($in['source'] === 'imap' && $in['methods'] === '') {
            $in['server'] = ''; // from before we kept what it answers for: test again
        }

        return ['source' => array_key_exists($in['source'], self::SOURCES) ? $in['source'] : '', 'port' => (int) $in['port'] ?: 993, 'reply' => (bool) $in['reply'], 'start' => (bool) $in['start'], 'hops' => (int) $in['hops'], 'start_tag' => (int) $in['start_tag']] + $in;
    }

    /** Where to write to start a discussion under a tag: gear@post.example.com, or post+gear@example.com without a domain for it. */
    public function tagAddress(string $slug): string
    {
        $in = $this->current();
        if ($in['start_domain'] !== '') {
            return $slug.'@'.$in['start_domain'];
        }

        return $in['start_address'] === '' ? '' : Str::beforeLast($in['start_address'], '@').'+'.$slug.'@'.Str::afterLast($in['start_address'], '@');
    }

    /** @return array{slug: string|null}|null the tag an address stands for (null: the community's own), or null when it's not one of ours */
    public function startsAt(string $address): ?array
    {
        $in = $this->current();
        [$name, $domain] = [Str::beforeLast(Str::lower($address), '@'), Str::afterLast(Str::lower($address), '@')];
        if ($in['start_domain'] !== '' && $domain === Str::lower($in['start_domain'])) {
            return ['slug' => $name];
        }
        [$own, $ownDomain] = [Str::beforeLast(Str::lower($in['start_address']), '@'), Str::afterLast(Str::lower($in['start_address']), '@')];
        if ($in['start_address'] === '' || $domain !== $ownDomain) {
            return null;
        }

        return $name === $own ? ['slug' => null] : (str_starts_with($name, $own.'+') ? ['slug' => substr($name, strlen($own) + 1)] : null);
    }

    /** @param array<string, mixed> $change */
    public function save(array $change): void
    {
        if (array_key_exists('secret', $change)) {
            $change['secret'] = (string) $change['secret'] === '' ? '' : Crypt::encryptString((string) $change['secret']);
        }
        $this->settings->set(self::KEY, $change + $this->current());
    }

    /** @param In $in as current() gave it, when what replaced it didn't work */
    public function restore(array $in): void
    {
        $in['source'] === '' ? $this->settings->forget(self::KEY) : $this->settings->set(self::KEY, $in);
    }

    public function secret(): string
    {
        $secret = $this->current()['secret'];
        try {
            return $secret === '' ? '' : Crypt::decryptString($secret);
        } catch (DecryptException) {
            throw new CannotCollect('The saved mailbox password can’t be read: this site’s APP_KEY has changed since. Enter it again in Admin → Email.');
        }
    }

    /** The secret address a service hands mail over to. */
    public function url(string $service): string
    {
        $token = $this->settings->get('mail.in_token');
        if (! is_string($token) || $token === '') {
            $token = Str::random(40);
            $this->settings->set('mail.in_token', $token);
        }

        // Mailgun sends the email as it came only to an address that ends in "mime".
        return route('forumwright.mail.in', ['service' => $service, 'token' => $token]).($service === 'mailgun' ? '/mime' : '');
    }

    /**
     * Write to our own reply address. Whatever collects mail should find it within a minute or two.
     *
     * @throws \Throwable when it couldn't even leave
     */
    public function sendTest(): void
    {
        $address = $this->testAddress(true);
        $code = $this->test()['code'] ?? '';
        $refused = app(Delivery::class)->attempt(fn () => Mail::raw("This is how your site checks that replies reach it. You can ignore it.\n\nCode: {$code}", function (Message $m) use ($address): void {
            $m->to($address)->subject('Do replies arrive?');
            $m->getSymfonyMessage()->getHeaders()->addTextHeader('Authentication-Results', self::PROBE.'; dkim=pass header.d=example.org')->addTextHeader(Delivery::HEADER, 'test');
        }));
        if ($refused !== null) {
            throw new RuntimeException($refused);
        }
    }

    /** The address our test goes to. Writing to it from any mailbox shows that mail arrives too, for a day. */
    public function testAddress(bool $new = false): string
    {
        $test = $this->test();
        if ($new || $test === null) {
            $test = ['token' => ReplyAddresses::token(), 'code' => ReplyAddresses::token(), 'at' => time(), 'arrived' => null];
            $this->settings->set(self::TEST, $test);
        }
        $base = $this->current()['address'];

        return Str::beforeLast($base, '@').'+'.$test['token'].'@'.Str::afterLast($base, '@');
    }

    /** @return array{token: string, code: string, at: int, arrived: int|null}|null the code is only in the text of the test we write ourselves: some senders drop headers they don't know, and some mail servers take them out */
    public function test(): ?array
    {
        $test = $this->settings->get(self::TEST);

        return is_array($test) && isset($test['token'], $test['at']) ? ['token' => (string) $test['token'], 'code' => (string) ($test['code'] ?? ''), 'at' => (int) $test['at'], 'arrived' => isset($test['arrived']) ? (int) $test['arrived'] : null] : null;
    }

    /**
     * Is this for the address our test went to? Then mail gets here. From the test we wrote ourselves we also learn who checks
     * senders: the name our mail server signs with, or which lines the service writes. Any other email can carry the
     * header of someone else's server.
     */
    public function tested(Arrived $mail): bool
    {
        $test = $this->test();
        if ($test === null || $test['at'] < time() - 86400 || ! str_contains($mail->to, '+'.$test['token'].'@')) {
            return false;
        }
        $this->settings->set(self::TEST, ['arrived' => time()] + $test);
        $source = $this->current()['source'];
        if ($source === 'imap') {
            $server = $test['code'] !== '' && str_contains($mail->text, $test['code']) ? SenderCheck::serverOf($mail->checks) : '';
            $methods = SenderCheck::methods($mail->checks);
            if ($server !== '' && $server !== self::PROBE && $methods !== '') {
                $this->save(['server' => $server, 'methods' => $methods, 'hops' => $mail->hops]);
            }
        } elseif (in_array($source, self::HEADERS, true)) {
            $this->save(['server' => $mail->checks]);
        }

        return true;
    }

    public function forgetTest(): void
    {
        $this->settings->forget(self::TEST);
    }

    /** Kept outside the settings: it changes every minute. */
    public function looked(?string $wrong): void
    {
        Cache::forever('forumwright:mail-in', ['at' => time(), 'wrong' => $wrong]);
    }

    /**
     * Emails that went wrong here, and when each is tried again. Forgotten a week after the last try.
     *
     * @return array<string, array{tries: int, next: int, last: int}>
     */
    public function stuck(): array
    {
        $all = Cache::get('forumwright:mail-in-stuck');

        return array_filter(is_array($all) ? $all : [], fn ($s) => is_array($s) && $s['last'] > time() - 7 * 86400);
    }

    public function forgetStuck(): void
    {
        Cache::forget('forumwright:mail-in-stuck');
    }

    /** @param array{tries: int, next: int, last: int}|null $how null when it's dealt with */
    public function stick(string $id, ?array $how): void
    {
        $all = $this->stuck();
        unset($all[$id]);
        Cache::forever('forumwright:mail-in-stuck', $how === null ? $all : $all + [$id => $how]);
    }

    /** @return array{at: int, wrong: string|null}|null when we last looked, and what went wrong */
    public function lastLook(): ?array
    {
        $look = Cache::get('forumwright:mail-in');

        return is_array($look) ? ['at' => (int) $look['at'], 'wrong' => $look['wrong'] === null ? null : (string) $look['wrong']] : null;
    }
}
