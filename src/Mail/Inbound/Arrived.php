<?php

namespace Forumwright\Mail\Inbound;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** One email that came in, the same shape whichever way it reached us. */
final class Arrived
{
    /**
     * @param  string  $to  the address it was delivered to (the envelope, not the To header)
     * @param  string|null  $from  its one sender, or null when it names none or several
     * @param  bool  $aligned  SPF or DKIM passes for the sender's own domain, says a server we trust
     * @param  bool  $sure  that server says something about every email, so nobody else can have said it
     * @param  bool  $refused  the domain has a DMARC policy and this fails it
     * @param  string|null  $automatic  why a machine sent it, or null when a person did
     * @param  string  $checks  what the server that took it in wrote about the sender, as it was
     * @param  int  $hops  how many "Received" lines stand above that
     * @param  list<array{name: string, type: string, bytes: string}>  $files
     */
    public function __construct(
        public readonly string $to,
        public readonly ?string $from,
        public readonly string $subject,
        public readonly string $text,
        public readonly string $messageId,
        public readonly bool $aligned,
        public readonly bool $refused = false,
        public readonly ?string $automatic = null,
        public readonly bool $junk = false,
        public readonly array $files = [],
        public readonly ?CarbonImmutable $date = null,
        public readonly string $checks = '',
        public readonly bool $sure = true,
        public readonly int $hops = 0,
    ) {}

    /**
     * The same email can come twice (its sender tried again after an error on our side), each time with a new id from
     * the service. Its own Message-ID and the address stay the same; without one, everything we know about it is used.
     */
    public function fingerprint(): string
    {
        $own = trim($this->messageId) !== '' ? trim($this->messageId) : implode("\n", ['none', $this->from, $this->date?->toIso8601String(), $this->subject, hash('sha256', $this->text)]);

        return hash('sha256', $own."\n".Str::lower($this->to));
    }

    /** The same email, with what a service told us about its sender. */
    public function checked(bool $aligned, bool $refused, bool $junk, ?string $checks = null): self
    {
        return new self($this->to, $this->from, $this->subject, $this->text, $this->messageId, $aligned, $refused, $this->automatic, $junk, $this->files, $this->date, $checks ?? $this->checks);
    }
}
