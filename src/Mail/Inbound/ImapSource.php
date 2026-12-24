<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Settings\Settings;

/**
 * A mailbox we look in every minute. We start with what comes after it was set up (nobody's old mail is read) and remember
 * how far we got, so someone reading the mailbox in a mail app doesn't hide a reply from us.
 */
final class ImapSource implements Source
{
    private const PLACE = 'mail.in_place';

    private const MAX_SIZE = 26214400;

    private ?ImapClient $imap = null;

    private int $validity = 0;

    public function __construct(private readonly MailIn $setup, private readonly Settings $settings) {}

    public function waiting(int $limit): iterable
    {
        $this->imap = $this->connect();
        $box = $this->imap->open();
        $this->validity = $box['validity'];
        $place = $this->place();
        if ($place === null) {
            $this->remember($box['next'] - 1, []);

            return [];
        }
        // The host rebuilt the mailbox and numbered it anew: look at the last days again, repeats are recognized.
        $same = $place['validity'] === $box['validity'];
        $new = $this->imap->since($same ? $place['uid'] + 1 : 1, $same ? null : 3);

        return array_map(fn (int $uid) => $box['validity'].'-'.$uid, array_slice(array_merge($same ? $place['later'] : [], $new), 0, $limit));
    }

    public function get(string $id): ?Arrived
    {
        $size = $this->imap?->size(self::uid($id));
        $raw = $size === null || $size > self::MAX_SIZE ? null : $this->imap->raw(self::uid($id));

        $in = $this->setup->current();

        return $raw === null ? null : ReadMail::raw($raw, $in['server'], ours: fn (string $address) => $this->setup->startsAt($address) !== null, methods: $in['methods'], hops: $in['hops']);
    }

    /** What we made something of goes; anything that wasn't for us stays where it is. */
    public function done(string $id, string $outcome): void
    {
        if (in_array($outcome, ['posted', 'started', 'held', 'refused', 'repeat', 'test'], true)) {
            $this->imap?->delete(self::uid($id));
        }
        $this->passed(self::uid($id), false);
    }

    public function later(string $id): void
    {
        $this->passed(self::uid($id), true);
    }

    public function close(): void
    {
        $this->imap?->close();
        $this->imap = null;
    }

    /** Sign in and find the place to start from (the same mailbox goes on where it was): throws what's wrong, for the form. */
    public function begin(): void
    {
        try {
            $this->waiting(1);
        } finally {
            $this->close();
        }
    }

    private function connect(): ImapClient
    {
        $in = $this->setup->current();

        return new ImapClient($in['host'], $in['port'], $in['username'], $this->setup->secret());
    }

    /** An email's number means something only in one numbering of the mailbox, so its name holds both. */
    private static function uid(string $id): int
    {
        return (int) substr((string) strrchr($id, '-'), 1);
    }

    private function passed(int $uid, bool $later): void
    {
        $place = $this->place();
        if ($place === null || $place['validity'] !== $this->validity) {
            $place = ['uid' => 0, 'later' => []];
        }
        $rest = array_values(array_diff($place['later'], [$uid]));
        $this->remember(max($place['uid'], $uid), $later ? [...$rest, $uid] : $rest);
    }

    /** @return array{validity: int, uid: int, later: list<int>}|null null for a mailbox we haven't looked in */
    private function place(): ?array
    {
        $p = $this->settings->get(self::PLACE);

        return is_array($p) && ($p['box'] ?? '') === $this->box() ? ['validity' => (int) $p['validity'], 'uid' => (int) $p['uid'], 'later' => array_values(array_map(intval(...), (array) $p['later']))] : null;
    }

    /** @param list<int> $later the ones before it that are still to do */
    private function remember(int $uid, array $later): void
    {
        $place = ['box' => $this->box(), 'validity' => $this->validity, 'uid' => $uid, 'later' => $later];
        if ($this->settings->get(self::PLACE) !== $place) {
            $this->settings->set(self::PLACE, $place);
        }
    }

    private function box(): string
    {
        $in = $this->setup->current();

        return sha1($in['host'].' '.$in['username']);
    }

    /** Replies go somewhere else now. Coming back later mustn't post everything that arrived in between. */
    public function forget(): void
    {
        $this->settings->forget(self::PLACE);
    }
}
