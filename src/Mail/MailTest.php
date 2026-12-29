<?php

namespace Forumwright\Mail;

use Forumwright\Members\Zones;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * "Send me a test": one real email, telling each step apart (found the server, signed in, took the message), so
 * a failure says which one and what to try. Also used by the installer, before there is a database.
 *
 * @phpstan-import-type Setup from MailSetup
 *
 * @phpstan-type Step array{ok: bool, title: string, text: string}
 */
final class MailTest
{
    /**
     * @param  Setup  $setup  with the password readable
     * @return list<Step>
     */
    public function run(MailSetup $mail, array $setup, string $to, string $site): array
    {
        if ($problem = self::missing($setup)) {
            return [['ok' => false, 'title' => 'Something is missing', 'text' => $problem]];
        }
        try {
            $email = $this->email($setup, $to, $site);
            $transport = $mail->transport($setup, 10);
        } catch (Throwable $e) {
            return [['ok' => false, 'title' => 'That can’t work yet', 'text' => mb_substr($e->getMessage(), 0, 300)]];
        }

        return $transport instanceof EsmtpTransport ? $this->smtp($transport, $setup, $email, $to) : $this->api($transport, $setup, $email, $to);
    }

    /** @param list<Step> $steps */
    public static function passed(array $steps): bool
    {
        return $steps !== [] && collect($steps)->every(fn (array $s) => $s['ok']);
    }

    /** @param Setup $s */
    public static function missing(array $s): ?string
    {
        return match (true) {
            ! filter_var($s['from_address'], FILTER_VALIDATE_EMAIL) => 'Enter the address your emails come from, like hello@your-site.com.',
            $s['service'] === 'postmark' && $s['secret'] === '' => 'Enter the server’s API token from Postmark.',
            $s['service'] === 'mailwright' && ! preg_match('#^https?://[^/\s]+#', $s['host']) => 'Enter Mailwright’s address, like https://mail.your-site.com.',
            $s['service'] === 'mailwright' && $s['secret'] === '' => 'Enter the site key from Mailwright.',
            in_array($s['service'], ['mailgun', 'ses'], true) && ($s['username'] === '' || $s['secret'] === '') => 'Enter the SMTP username and password.',
            $s['host'] === '' || preg_match('/[\s\/]/', $s['host']) && $s['service'] !== 'mailwright' => 'Enter the mail server’s name, like smtp.your-host.com.',
            $s['port'] < 1 || $s['port'] > 65535 => 'The port is a number, usually 587 or 465.',
            $s['username'] !== '' && $s['secret'] === '' => 'Enter the password too.',
            default => null,
        };
    }

    /**
     * @param  Setup  $setup
     * @return list<Step>
     */
    private function smtp(EsmtpTransport $transport, array $setup, Email $email, string $to): array
    {
        $host = $setup['host'];
        $stream = $transport->getStream();
        try {
            $transport->start();
        } catch (TransportExceptionInterface $e) {
            $said = $this->said($e);
            $all = $e->getMessage();
            if (str_contains($all, 'Failed to authenticate')) {
                return [$this->found($setup, $stream), ['ok' => false, 'title' => 'It refused the password', 'text' => 'The server said: '.$said.' '.$this->passwordHint($setup)]];
            }
            if (str_contains($all, 'Failed to find an authenticator')) {
                return [$this->found($setup, $stream), ['ok' => false, 'title' => 'It doesn’t take a password here', 'text' => 'This server offers no way to sign in that we know. Check the port with your host: it’s usually 587 or 465.']];
            }
            if (str_contains($all, 'TLS required')) {
                return [['ok' => true, 'title' => 'Found '.$host, 'text' => 'Answered on port '.$setup['port'].'.'], ['ok' => false, 'title' => 'The connection isn’t encrypted', 'text' => 'Your password would travel readable, so we stopped. Try port 465 or 587.']];
            }
            if (preg_match('/certificate|STARTTLS|SSL|crypto/i', $all)) {
                return [['ok' => true, 'title' => 'Found '.$host, 'text' => 'Answered on port '.$setup['port'].'.'], ['ok' => false, 'title' => 'The secure connection failed', 'text' => 'Its certificate may be for another name. Ask your host for the server name to use. It said: '.$said]];
            }

            return [['ok' => false, 'title' => 'Couldn’t reach '.$host, 'text' => $this->reachHint($setup, $said)]];
        }
        $steps = [$this->found($setup, $stream)];
        $user = $setup['service'] === 'postmark' ? 'your Postmark token' : $setup['username'];
        if ($user !== '') {
            $steps[] = ['ok' => true, 'title' => 'Signed in', 'text' => $setup['service'] === 'postmark' ? 'With your server’s token.' : 'As '.$user.'.'];
        }
        try {
            $transport->send($email);
            $steps[] = $this->took($to);
        } catch (TransportExceptionInterface $e) {
            $steps[] = ['ok' => false, 'title' => 'It didn’t take the message', 'text' => 'The server said: '.$this->said($e).' '.$this->fromHint($setup)];
        }
        $transport->stop();

        return $steps;
    }

    /**
     * @param  Setup  $setup
     * @return list<Step>
     */
    private function api(TransportInterface $transport, array $setup, Email $email, string $to): array
    {
        $host = (string) (parse_url($setup['host'], PHP_URL_HOST) ?: $setup['host']);
        $found = ['ok' => true, 'title' => 'Found '.$host, 'text' => str_starts_with($setup['host'], 'https:') ? 'Answered, encrypted.' : 'Answered.'];
        try {
            $transport->send($email);
        } catch (TransportExceptionInterface $e) {
            $said = $this->said($e);

            return match ((int) $e->getCode()) {
                0 => [['ok' => false, 'title' => 'Couldn’t reach '.$host, 'text' => $said]],
                401 => [$found, ['ok' => false, 'title' => 'It refused the key', 'text' => 'Copy the site key again from Mailwright, all of it. '.$said]],
                403 => [$found, ['ok' => false, 'title' => 'The key may not send from here', 'text' => 'Check that the key covers '.$setup['from_address'].' and this server’s address. '.$said]],
                default => [$found, ['ok' => false, 'title' => 'It didn’t take the message', 'text' => $said]],
            };
        }

        return [$found, ['ok' => true, 'title' => 'Took your key', 'text' => 'It may send as '.$setup['from_address'].'.'], $this->took($to)];
    }

    /**
     * @param  Setup  $setup
     * @return Step
     */
    private function found(array $setup, mixed $stream): array
    {
        $crypto = $stream instanceof SocketStream && ($stream->isTLS() || str_contains($stream->getDebug(), '> STARTTLS'));

        return ['ok' => true, 'title' => 'Found '.$setup['host'], 'text' => 'Answered on port '.$setup['port'].($crypto ? ', encrypted.' : '. Not encrypted.')];
    }

    /** @return Step */
    private function took(string $to): array
    {
        return ['ok' => true, 'title' => 'Took the message', 'text' => 'Look for it at '.$to.'. If it’s in spam, “Will it reach the inbox?” in Admin → Email says why.'];
    }

    /** @param Setup $setup */
    private function passwordHint(array $setup): string
    {
        return match (true) {
            $setup['service'] === 'postmark' => 'Copy the token again from Postmark: Servers → your server → API Tokens.',
            $setup['service'] === 'mailgun' => 'Use the SMTP credentials of your sending domain, not your account’s sign-in. EU domains need the EU region.',
            $setup['service'] === 'ses' => 'Amazon’s SMTP password is made in the SES console. An access key’s secret doesn’t work here.',
            ! str_contains($setup['username'], '@') => 'Many hosts want the full email address as the username, and some want an app password.',
            default => 'Check it for a missing character. Gmail, Outlook and others want an app password, not your usual one.',
        };
    }

    /** The server's words as a sentence, since ours follow them. */
    private function said(Throwable $e): string
    {
        return rtrim(WatchedTransport::said($e->getMessage()), '. ').'.';
    }

    /** @param Setup $setup */
    private function reachHint(array $setup, string $said): string
    {
        if (str_contains($said, 'getaddrinfo') || str_contains($said, 'not known')) {
            return 'There’s no server with that name. Check the spelling.';
        }
        $other = match ($setup['service']) {
            'postmark', 'mailgun' => 'Port 2525 often works when a host blocks the usual ones.',
            'ses' => 'Port 2587 often works when a host blocks the usual ones.',
            default => $setup['port'] === 465 ? 'Try port 587.' : 'Try port 465.',
        };

        return 'Nothing answered on port '.$setup['port'].'. '.$other.' Some hosts block outgoing mail until you ask them to open it.';
    }

    /** @param Setup $setup */
    private function fromHint(array $setup): string
    {
        return match ($setup['service']) {
            'postmark' => 'Postmark only sends from addresses you’ve confirmed there: check '.$setup['from_address'].'.',
            'ses' => 'Confirm '.$setup['from_address'].' (or its domain) in SES. A new SES account also only sends to addresses you’ve confirmed, until Amazon lifts that.',
            'mailgun' => 'The From address should be on the domain you added to Mailgun.',
            default => 'Many servers only send from their own addresses: check that '.$setup['from_address'].' is one of theirs.',
        };
    }

    /** @param Setup $setup */
    private function email(array $setup, string $to, string $site): Email
    {
        $say = 'This is the test you asked for. '.$site.' can send email.';
        $now = Zones::reader(now()) ?? now();
        $sent = 'Sent '.$now->toDayDateTimeString().' ('.Zones::city($now->getTimezone()->getName()).').';

        return (new Email)->from(new Address($setup['from_address'], $setup['from_name'] ?: $site))->to($to)
            ->subject('It works: email from '.$site)
            ->text($say."\n\n".$sent)
            ->html($this->page($say, $sent));
    }

    /** As every email looks. While the site is being installed there's no name, color or logo yet: then it's a plain one. */
    private function page(string $say, string $sent): string
    {
        try {
            return view('forumwright::mail.frame', ['frame' => Frame::people()->heading('It works')->preview($say)->text($say)->small($sent)])->render();
        } catch (Throwable) {
            return '<div style="font:16px/1.6 -apple-system,Segoe UI,Roboto,sans-serif;max-width:520px;margin:0 auto;padding:28px 20px;color:#1c2330"><div style="height:6px;width:64px;border-radius:6px;background:#0a7a5e"></div><h1 style="font-size:24px;margin:18px 0 8px">It works</h1><p style="margin:0">'.e($say).'</p><p style="margin:18px 0 0;font-size:13px;color:#5a6474">'.e($sent).'</p></div>';
        }
    }
}
