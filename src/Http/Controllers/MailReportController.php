<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Mail\Delivery;
use Forumwright\Mail\Jobs\ConfirmSesTopic;
use Forumwright\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Bounce and spam reports from the sending service. Only a missing mailbox or a spam mark stops our emails to an
 * address; a full mailbox, a slow server or a filter's no doesn't. The secret token in the address is the proof.
 */
final class MailReportController extends Controller
{
    public function __construct(private readonly Delivery $delivery, private readonly Settings $settings) {}

    public function __invoke(Request $request, string $service, string $token): Response
    {
        $known = $this->settings->get('mail.report_token');
        abort_unless(is_string($known) && $known !== '' && hash_equals($known, $token), 404);

        // Amazon sends JSON as text/plain.
        $data = json_decode($request->getContent(), true);
        if (is_array($data)) {
            match ($service) {
                'postmark' => $this->postmark($data),
                'mailgun' => $this->mailgun($data),
                'ses' => $this->ses($data),
                default => $this->mailwright($data),
            };
            if ($this->settings->get('mail.reports_from') !== $service) {
                $this->settings->set('mail.reports_from', $service);
            }
        }

        return response()->noContent();
    }

    /** @param array<string, mixed> $d */
    private function postmark(array $d): void
    {
        $to = self::text($d['Email'] ?? '');
        if (($d['RecordType'] ?? '') === 'SpamComplaint') {
            $this->delivery->complained($to, is_array($d['Metadata'] ?? null) ? self::text($d['Metadata']['kind'] ?? '') : null);
        } elseif (($d['RecordType'] ?? '') === 'Bounce' && in_array($d['Type'] ?? '', ['HardBounce', 'BadEmailAddress'], true)) {
            $this->delivery->bounced($to, self::text($d['Details'] ?? '') ?: self::text($d['Description'] ?? ''));
        }
    }

    /** @param array<string, mixed> $d */
    private function mailgun(array $d): void
    {
        $e = is_array($d['event-data'] ?? null) ? $d['event-data'] : [];
        $to = self::text($e['recipient'] ?? '');
        if (($e['event'] ?? '') === 'complained') {
            $this->delivery->complained($to, is_array($e['user-variables'] ?? null) ? self::text($e['user-variables']['kind'] ?? '') : null);
        } elseif (($e['event'] ?? '') === 'failed' && ($e['severity'] ?? '') === 'permanent') {
            $s = is_array($e['delivery-status'] ?? null) ? $e['delivery-status'] : [];
            $said = trim(self::text($s['code'] ?? '').' '.self::text($s['enhanced-code'] ?? '').' '.(self::text($s['message'] ?? '') ?: self::text($s['description'] ?? '')));
            ($e['reason'] ?? '') === 'suppress-bounce' || Delivery::gone($said) ? $this->delivery->bounced($to, $said) : $this->delivery->givenUp($to);
        }
    }

    /** @param array<string, mixed> $d */
    private function ses(array $d): void
    {
        if (($d['Type'] ?? '') === 'SubscriptionConfirmation') {
            ConfirmSesTopic::dispatch(self::text($d['SubscribeURL'] ?? ''));

            return;
        }
        // Through SNS the report is a string inside; with "raw delivery" it is the body itself.
        $m = is_string($d['Message'] ?? null) ? json_decode($d['Message'], true) : $d;
        if (! is_array($m)) {
            return;
        }
        $type = $m['notificationType'] ?? $m['eventType'] ?? '';
        if ($type === 'Bounce' && ($m['bounce']['bounceType'] ?? '') === 'Permanent') {
            foreach ((array) ($m['bounce']['bouncedRecipients'] ?? []) as $r) {
                $this->delivery->bounced(self::text($r['emailAddress'] ?? ''), self::text($r['diagnosticCode'] ?? ''));
            }
        } elseif ($type === 'Complaint') {
            $kind = collect((array) ($m['mail']['headers'] ?? []))->firstWhere('name', Delivery::HEADER)['value'] ?? null;
            foreach ((array) ($m['complaint']['complainedRecipients'] ?? []) as $r) {
                $this->delivery->complained(self::text($r['emailAddress'] ?? ''), self::text($kind));
            }
        }
    }

    /** @param array<string, mixed> $d */
    private function mailwright(array $d): void
    {
        $said = self::text($d['data']['reply'] ?? '');
        if (($d['type'] ?? '') === 'delivery.failed') { // it tries for days before it says so
            $to = self::text($d['data']['recipient'] ?? '');
            Delivery::gone($said) ? $this->delivery->bounced($to, $said) : $this->delivery->givenUp($to);
        }
    }

    private static function text(mixed $v): string
    {
        return is_string($v) || is_int($v) ? trim((string) $v) : '';
    }
}
