<?php

namespace Forumwright\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends through Mailwright's send API with a site sender key.
 * One-click unsubscribe (RFC 8058) goes as Mailwright's own fields, so the header is never mangled.
 */
final class MailwrightTransport extends AbstractTransport
{
    public function __construct(private readonly string $url, private readonly string $key)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            throw new TransportException('Mailwright sends structured messages only, not raw ones.');
        }
        $email = MessageConverter::toEmail($original);
        $payload = [
            'from' => $this->address($email->getFrom()[0] ?? null),
            'to' => array_map($this->address(...), $message->getEnvelope()->getRecipients()),
            'subject' => (string) $email->getSubject(),
        ];
        // Only the parts the message has: an empty string would become an empty text part.
        foreach (['text' => $email->getTextBody(), 'html' => $email->getHtmlBody()] as $part => $body) {
            if (is_string($body) && $body !== '') {
                $payload[$part] = $body;
            }
        }
        if ($replyTo = $email->getReplyTo()) {
            $payload['reply_to'] = array_map($this->address(...), $replyTo);
        }
        $headers = $email->getHeaders();
        if ($headers->has('List-Unsubscribe')) {
            $payload['list_unsubscribe'] = trim((string) $headers->get('List-Unsubscribe')?->getBodyAsString(), '<> ');
            $payload['list_unsubscribe_post'] = $headers->has('List-Unsubscribe-Post');
        }

        // Mailwright takes no free-form headers, but it knows these two.
        if ($headers->has('References') && preg_match_all('/<[^<>\s]+>/', (string) $headers->get('References')?->getBodyAsString(), $refs)) {
            $payload['references'] = $refs[0];
        }
        if (in_array($auto = $headers->get('Auto-Submitted')?->getBodyAsString(), ['auto-generated', 'auto-replied'], true)) {
            $payload['auto_submitted'] = $auto;
        }

        try {
            $response = Http::withToken($this->key)->acceptJson()->timeout(15)
                ->post(rtrim($this->url, '/').'/api/v1/send', $payload);
        } catch (\Throwable $e) {
            throw new TransportException('Mailwright could not be reached: '.$e->getMessage(), 0, $e);
        }
        if ($response->status() !== 202) {
            $why = $response->json('error') ?? $response->json('message');
            $said = 'Mailwright refused the message (HTTP '.$response->status().').'.(is_string($why) && $why !== '' ? ' '.mb_substr($why, 0, 300) : '');
            // Something about this one message, not about the key, the limit or the server.
            throw in_array($response->status(), [400, 413, 422], true) ? new UnexpectedResponseException($said, $response->status()) : new TransportException($said, $response->status());
        }
    }

    private function address(?Address $address): string
    {
        if ($address === null) {
            throw new TransportException('A message needs a From address.');
        }

        return $address->getName() !== '' ? sprintf('%s <%s>', $address->getName(), $address->getAddress()) : $address->getAddress();
    }

    public function __toString(): string
    {
        return 'mailwright';
    }
}
