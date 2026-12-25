<?php

namespace Forumwright\Mail;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Any way of sending, with an eye on what goes wrong: an address the server says doesn't exist is stopped (that's no
 * error, and never holds up the emails after it); "not now" gives it a rest; anything else is remembered for Admin → Email.
 */
final class WatchedTransport implements TransportInterface
{
    public function __construct(private readonly TransportInterface $inner, private readonly Delivery $delivery) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        try {
            $sent = $this->inner->send($message, $envelope);
        } catch (TransportExceptionInterface $e) {
            $said = self::said($e->getMessage());
            $to = $message instanceof Email ? $message->getTo() : [];
            $aboutThem = self::refused($e) === 'recipient';
            if ($aboutThem && count($to) === 1 && Delivery::gone($said)) {
                if ($this->delivery->refusedAsGone($to[0]->getAddress(), $said)) {
                    return null;
                }
            } else {
                $this->delivery->failed($said, one: $aboutThem && ! Delivery::saysNotNow($e, $said));
            }
            if (Delivery::saysNotNow($e, $said)) {
                $this->delivery->rest($said, $e instanceof UnexpectedResponseException || $e->getCode() !== 0);
            }
            // A page never breaks because an email couldn't leave (signing up, asking for a new password). A queued
            // job does fail, so the queue tries it again.
            if (request()->route() !== null) {
                report($e);

                return null;
            }
            throw $e;
        }
        $this->delivery->worked();

        return $sent;
    }

    /**
     * What the server said no to. Only a no to the recipient says anything about their address: a no to our sender
     * or our account comes with the same words ("address unknown", "account disabled") and is about us.
     *
     * @return 'recipient'|'message'|'us'
     */
    public static function refused(TransportExceptionInterface $e): string
    {
        if (! $e instanceof UnexpectedResponseException) {
            return 'us';
        }
        // Symfony keeps the conversation with the server: the last thing we said is what it answered.
        if (! preg_match_all('/^(?:\[[^\]]*\] )?> *(\S.*)$/m', $e->getDebug(), $m)) {
            return 'message'; // an API that looked at this message and said no
        }
        $last = strtoupper((string) end($m[1]));

        return match (true) {
            str_starts_with($last, 'RCPT TO') => 'recipient',
            str_starts_with($last, 'DATA'), str_starts_with($last, '.') => 'message',
            default => 'us',
        };
    }

    /** The server's own words, out of Symfony's sentence around them. */
    public static function said(string $message): string
    {
        // Postmark's username is its token: never keep one.
        $message = (string) preg_replace('/with username ".*?"/', 'with that username', $message);
        $said = preg_match('/with message "(.+?)"/s', $message, $m) ? $m[1] : $message;

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $said)), 0, 400);
    }

    public function __toString(): string
    {
        return (string) $this->inner;
    }
}
