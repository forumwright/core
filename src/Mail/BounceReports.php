<?php

namespace Forumwright\Mail;

use Forumwright\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/** Turning on bounce reports: with one click where the service lets us, by pasting an address where it doesn't. */
final class BounceReports
{
    /** We can switch these on ourselves with the key we send with. */
    public const AUTOMATIC = ['postmark', 'mailwright'];

    public const POSSIBLE = ['postmark', 'mailgun', 'ses', 'mailwright'];

    public function __construct(private readonly MailSetup $mail, private readonly Settings $settings) {}

    public function on(string $service): bool
    {
        return in_array($service, self::POSSIBLE, true) && $this->settings->get('mail.reports_from') === $service;
    }

    /** @return string|null what went wrong */
    public function turnOn(): ?string
    {
        $setup = $this->mail->open();
        $url = $this->mail->reportUrl($setup['service']);
        if (! str_starts_with($url, 'https://')) {
            return 'Your site needs an https:// address first: the service only reports to secure ones.';
        }
        try {
            if ($setup['service'] === 'postmark') {
                $api = Http::withHeaders(['X-Postmark-Server-Token' => $setup['secret']])->acceptJson()->timeout(15)->throw();
                if (! collect((array) $api->get('https://api.postmarkapp.com/webhooks')->json('Webhooks'))->contains('Url', $url)) {
                    $api->post('https://api.postmarkapp.com/webhooks', ['Url' => $url, 'MessageStream' => 'outbound', 'Triggers' => ['Bounce' => ['Enabled' => true, 'IncludeContent' => false], 'SpamComplaint' => ['Enabled' => true, 'IncludeContent' => false]]]);
                }
            } elseif ($setup['service'] === 'mailwright') {
                $api = Http::withToken($setup['secret'])->acceptJson()->timeout(15)->throw();
                $list = $api->get($setup['host'].'/api/v1/webhooks')->json();
                if (! collect((array) ($list['webhooks'] ?? $list))->contains('url', $url)) {
                    $api->post($setup['host'].'/api/v1/webhooks', ['url' => $url, 'events' => ['delivery.failed']]);
                }
            } else {
                return null;
            }
        } catch (RequestException $e) {
            $why = $e->response->json('Message') ?? $e->response->json('error');

            return 'The service said no (HTTP '.$e->response->status().').'.(is_string($why) ? ' '.mb_substr($why, 0, 200) : '');
        } catch (ConnectionException) {
            return 'The service didn’t answer. Try again in a moment.';
        }
        $this->settings->set('mail.reports_from', $setup['service']);

        return null;
    }

    /**
     * The services keep their own list of addresses they won't send to. True when this one isn't on it any more: we can
     * only ask Postmark, and even Postmark keeps an address that marked us as spam.
     */
    public function release(string $email): bool
    {
        $setup = $this->mail->open();
        if ($setup['service'] !== 'postmark') {
            return ! in_array($setup['service'], ['mailgun', 'ses'], true);
        }
        try {
            $answer = Http::withHeaders(['X-Postmark-Server-Token' => $setup['secret']])->acceptJson()->timeout(8)
                ->post('https://api.postmarkapp.com/message-streams/outbound/suppressions/delete', ['Suppressions' => [['EmailAddress' => $email]]]);
        } catch (ConnectionException $e) {
            report($e);

            return false;
        }

        return $answer->json('Suppressions.0.Status') === 'Deleted';
    }

    /** What staff can do about it when release() couldn't. */
    public function stillHeld(string $email): string
    {
        return $this->mail->name().' keeps its own list of addresses it won’t send to. If nothing arrives, take '.$email.' off it there.';
    }
}
