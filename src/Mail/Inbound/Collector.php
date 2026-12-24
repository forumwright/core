<?php

namespace Forumwright\Mail\Inbound;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Looks where mail waits and hands each one to the receiver. One at a time, and it's let go only once it's saved. */
final class Collector
{
    private const AT_ONCE = 50;

    /** Seconds we look for at most: well inside the lock, so there are never two of us. */
    private const LONGEST = 240;

    /** Minutes until an email that went wrong is tried again: a database that's away for an hour loses nothing. */
    private const AGAIN = [1, 5, 15, 60, 240, 480, 720];

    public function __construct(private readonly MailIn $setup, private readonly Receiver $receiver, private readonly Container $app) {}

    /** @return int how many we handled */
    public function run(): int
    {
        $in = $this->setup->current();
        if (! in_array($in['source'], MailIn::COLLECTED, true)) {
            return 0;
        }
        $lock = Cache::lock('forumwright:mail-in-run', 300);
        if (! $lock->get()) {
            return 0;
        }
        /** @var Source $source */
        $source = $this->app->make($in['source'] === 'imap' ? ImapSource::class : MailwrightSource::class);
        $n = 0;
        $until = time() + self::LONGEST;
        $stuck = $this->setup->stuck();
        try {
            foreach ($source->waiting(self::AT_ONCE + count($stuck)) as $id) {
                if (time() > $until) {
                    break;
                }
                $n += $this->one($source, $id, $stuck[$id] ?? null) ? 1 : 0;
            }
            $this->setup->looked(null);
        } catch (CannotCollect $e) {
            $this->setup->looked($e->getMessage());
        } finally {
            $source->close();
            $lock->release();
        }

        return $n;
    }

    /**
     * The try is counted before it starts: an email that makes PHP itself give up is one we never hear back from.
     *
     * @param  array{tries: int, next: int, last: int}|null  $was
     */
    private function one(Source $source, string $id, ?array $was): bool
    {
        $tries = $was['tries'] ?? 0;
        if ($tries > count(self::AGAIN)) {
            $source->done($id, 'broken'); // left where it is

            return false;
        }
        if ($was !== null && $was['next'] > time()) {
            $source->later($id);

            return false;
        }
        $this->setup->stick($id, ['tries' => $tries + 1, 'next' => time() + 60 * (self::AGAIN[$tries] ?? 0), 'last' => time()]);
        try {
            $mail = $source->get($id);
            $source->done($id, $mail === null ? 'gone' : $this->receiver->receive($mail));
        } catch (CannotCollect $e) {
            $source->later($id); // this one can't be fetched, or the way there broke: look again in a minute, past this one
            throw $e;
        } catch (Throwable $e) {
            report($e);
            $tries + 1 > count(self::AGAIN) ? $source->done($id, 'broken') : $source->later($id);

            return false;
        }
        $this->setup->stick($id, null);

        return true;
    }
}
