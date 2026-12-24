<?php

namespace Forumwright\Helper;

use Forumwright\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The only place that talks to the AI company, always from the queue. It sets the money aside first, never tries twice, and
 * pauses the helper when three different posts in a row failed.
 */
final class Client
{
    private const FAILURES = 'helper.failures';

    public function __construct(private readonly Setup $setup, private readonly Money $money, private readonly Settings $settings, private readonly Owners $owners) {}

    /**
     * @throws Stopped when the limit doesn't allow it: nothing was sent
     * @throws Trouble when no usable answer came
     */
    public function ask(Ask $ask): Said
    {
        $company = $this->setup->company();
        try {
            $key = $this->setup->key();
        } catch (Trouble $t) {
            if ($this->setup->paused() === null) { // it's the same for every post, so not a second one is tried
                $this->setup->pause($t->kind, null);
                $this->owners->tell($t->kind);
            }
            throw $t;
        }
        try {
            $said = $this->paid($ask, $company, $key);
        } catch (Trouble $t) {
            $this->failed($t, $ask);
            throw $t;
        }
        $this->fine();
        if ($this->money->firstTime('warned')) {
            $this->owners->tell('warn');
        }

        return $said;
    }

    /**
     * The smallest call there is, to see whether a key works. It counts toward the month like any other.
     *
     * @throws Stopped
     * @throws Trouble
     */
    public function test(string $company, #[\SensitiveParameter] string $key): void
    {
        $form = ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false];
        $this->paid(new Ask('test', Companies::ALL[$company]['check'], 'Fill in the form.', '{"ok":true}', $form, 300, 15), $company, $key);
    }

    /** It works again: what went wrong before no longer counts. */
    public function fine(): void
    {
        if ($this->settings->get(self::FAILURES) !== null) {
            $this->settings->forget(self::FAILURES);
        }
        $this->setup->resume();
    }

    /** Sets the money aside, asks once, and settles. */
    private function paid(Ask $ask, string $company, #[\SensitiveParameter] string $key): Said
    {
        $call = $this->money->hold($ask, Companies::cost($company, $ask->model, $ask->mostIn(), $ask->most));
        if (is_string($call)) {
            if ($call === 'month' && $this->money->firstTime('stopped')) {
                $this->owners->tell('limit');
            }
            throw new Stopped($call);
        }
        try {
            $said = $this->send($company, $ask, $key);
        } catch (Trouble $t) {
            // Only a call that may have been carried out keeps its money.
            if ($t->kind !== Trouble::LOST) {
                $this->money->undo($call, $ask);
            }
            throw $t;
        }
        if ($said->in !== null && $said->out !== null) {
            $this->money->settle($call, Companies::cost($company, $ask->model, $said->in, $said->out), $said->in, $said->out);
        }

        return $said;
    }

    private function send(string $company, Ask $ask, #[\SensitiveParameter] string $key): Said
    {
        ['url' => $url, 'headers' => $headers, 'body' => $body] = Companies::request($company, $ask, $key);
        try {
            $answer = Http::withHeaders($headers)->acceptJson()->asJson()->connectTimeout(4)->timeout($ask->seconds)->withoutRedirecting()->post($url, $body);
        } catch (ConnectionException $e) {
            // The client's own message can hold the address and what was sent: only our words go on.
            $never = preg_match('/cURL error (5|6|7|35|60)\b|Connection timed? ?out after|Failed to connect/i', $e->getMessage()) === 1;
            throw new Trouble($never ? Trouble::DOWN : Trouble::LOST, $never ? 'They can’t be reached.' : 'The answer didn’t come in time.');
        }
        if (! $answer->successful()) {
            throw Companies::trouble($answer->status(), $answer->json());
        }

        return Companies::read($company, (array) $answer->json());
    }

    /** One odd post isn't a reason to stop: each counts once, however often it fails. */
    private function failed(Trouble $t, Ask $ask): void
    {
        if ($ask->look === null) {
            return;
        }
        $before = $this->failures();
        $others = array_values(array_filter($before, fn (array $f): bool => $f['look'] !== $ask->look));
        $failures = [...array_slice($others, -4), ['at' => now()->getTimestamp(), 'why' => $t->kind, 'look' => $ask->look]];
        $this->settings->set(self::FAILURES, $failures);
        if (count($failures) < 3 || $this->setup->paused() !== null) {
            return;
        }
        $owner = in_array($t->kind, [Trouble::KEY, Trouble::CREDIT, Trouble::REFUSED], true);
        $this->setup->pause($t->kind, $owner ? null : 600);
        if ($owner || (count($failures) === 3 && count($others) === count($before))) {
            $this->owners->tell($owner ? $t->kind : 'down');
        }
    }

    /** @return list<array{at: int, why: string, look: int}> the latest failures in a row, one per post */
    public function failures(): array
    {
        return array_values((array) $this->settings->get(self::FAILURES, []));
    }
}
