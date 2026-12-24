<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Mail\Inbound\Arrived;
use Forumwright\Mail\Inbound\HandedOver;
use Forumwright\Mail\Inbound\MailIn;
use Forumwright\Mail\Inbound\Receiver;
use Forumwright\Mail\Jobs\CollectMail;
use Forumwright\Mail\Jobs\ConfirmSesTopic;
use Forumwright\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Where a sending service hands over mail that came in. The secret in the address is the proof it's them. We only say yes
 * once it's saved: anything else makes them try again, and a repeat is recognized.
 */
final class MailInController extends Controller
{
    public function __invoke(Request $request, Settings $settings, MailIn $setup, Receiver $receiver, string $service, string $token): Response
    {
        $known = $settings->get('mail.in_token');
        abort_unless(is_string($known) && $known !== '' && hash_equals($known, $token), 404);
        $in = $setup->current();
        if ($in['source'] !== $service) {
            return response('', 200); // turned off here, not there yet
        }
        /** @var array<string, mixed> $data */
        $data = $service === 'mailgun' ? $request->post() : (array) json_decode($request->getContent(), true);
        $mails = match ($service) {
            'postmark' => isset($data['OriginalRecipient']) ? [HandedOver::postmark($data, $in['server'])] : [],
            'mailgun' => array_filter([HandedOver::mailgun($data, $in['server'])]),
            'ses' => $this->ses($data),
            default => [],
        };
        if ($service === 'mailwright' && ($data['type'] ?? '') === 'inbound.received') {
            CollectMail::dispatch(); // it only says that something is waiting
        }
        foreach ($mails as $mail) {
            $receiver->receive($mail);
            if ($mail->checks === '' && $in['server'] !== '' && in_array($service, MailIn::HEADERS, true)) {
                $setup->save(['server' => '']); // it stopped checking senders: from now on these lines could be anyone's
            }
        }
        if ($mails !== []) {
            $setup->looked(null);
        }

        return response('', 200);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return list<Arrived>
     */
    private function ses(array $d): array
    {
        if (($d['Type'] ?? '') === 'SubscriptionConfirmation') {
            ConfirmSesTopic::dispatch(is_string($d['SubscribeURL'] ?? null) ? $d['SubscribeURL'] : '');

            return [];
        }
        $m = is_string($d['Message'] ?? null) ? json_decode($d['Message'], true) : $d;

        return is_array($m) && ($m['notificationType'] ?? '') === 'Received' ? HandedOver::ses($m) : [];
    }
}
