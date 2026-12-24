<?php

namespace Forumwright\Mail\Inbound;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Mail Mailwright keeps for this site. It checked the sender itself and tells us what it found. */
final class MailwrightSource implements Source
{
    public function __construct(private readonly MailIn $setup) {}

    public function waiting(int $limit): iterable
    {
        $items = $this->ask(fn (PendingRequest $http) => $http->get('/api/v1/inbound', ['limit' => $limit]))->json('items');

        return array_values(array_filter(array_map(fn ($i) => is_array($i) && is_string($i['id'] ?? null) ? $i['id'] : null, is_array($items) ? $items : [])));
    }

    /** Ask Mailwright to tell us when something arrives. Without it we still look every minute, so it's no error when it can't. */
    public function listen(): void
    {
        $url = $this->setup->url('mailwright');
        if (! str_starts_with($url, 'https://')) {
            return;
        }
        try {
            $hooks = $this->ask(fn (PendingRequest $http) => $http->get('/api/v1/webhooks'))->json('webhooks');
            if (! collect(is_array($hooks) ? $hooks : [])->contains('url', $url)) {
                $this->ask(fn (PendingRequest $http) => $http->post('/api/v1/webhooks', ['url' => $url, 'events' => ['inbound.received']]));
            }
        } catch (CannotCollect $e) {
            report($e);
        }
    }

    public function get(string $id): ?Arrived
    {
        $answer = $this->ask(fn (PendingRequest $http) => $http->get('/api/v1/inbound/'.rawurlencode($id)), [404]);
        if ($answer->status() === 404) {
            return null; // it ran out, or another run was first
        }
        /** @var array<string, mixed> $d */
        $d = (array) $answer->json();
        $files = [];
        foreach ((array) data_get($d, 'attachments') as $a) {
            if (count($files) < ReadMail::MAX_FILES && str_starts_with((string) data_get($a, 'contentType'), 'image/')) {
                $file = $this->ask(fn (PendingRequest $http) => $http->get('/api/v1/inbound/'.rawurlencode($id).'/attachments/'.(int) data_get($a, 'n')), [404]);
                if ($file->successful()) {
                    $files[] = ['name' => (string) data_get($a, 'filename'), 'type' => (string) data_get($a, 'contentType'), 'bytes' => $file->body()];
                }
            }
        }
        $from = mb_strtolower((string) data_get($d, 'from.email'));

        return new Arrived(
            to: (string) data_get($d, 'envelope.to'), from: filter_var($from, FILTER_VALIDATE_EMAIL) === false ? null : $from, subject: (string) data_get($d, 'subject'), text: data_get($d, 'textSource') === 'html' ? ReadMail::fromHtml((string) data_get($d, 'html')) : ReadMail::fit((string) data_get($d, 'text')), // the HTML still says what's quoted
            messageId: (string) data_get($d, 'messageId'), aligned: data_get($d, 'auth.aligned') === true && data_get($d, 'auth.dmarc.result') !== 'fail',
            refused: data_get($d, 'auth.dmarc.result') === 'fail' && data_get($d, 'auth.dmarc.policy') !== 'none',
            automatic: data_get($d, 'automatic') === true ? ((string) data_get($d, 'automaticReason') ?: 'auto-submitted') : null,
            junk: data_get($d, 'spam.junk') === true, files: $files, date: rescue(fn () => CarbonImmutable::parse((string) data_get($d, 'receivedAt')), null, false),
        );
    }

    /** One we couldn't handle stays there, until Mailwright lets it go. */
    public function done(string $id, string $outcome): void
    {
        if ($outcome === 'broken') {
            return;
        }
        $this->ask(fn (PendingRequest $http) => $http->delete('/api/v1/inbound/'.rawurlencode($id)), [404]);
    }

    public function later(string $id): void {}

    public function close(): void {}

    /**
     * @param  callable(PendingRequest): Response  $send
     * @param  list<int>  $fine
     */
    private function ask(callable $send, array $fine = []): Response
    {
        try {
            $answer = $send(Http::baseUrl(rtrim($this->setup->current()['host'], '/'))->withToken($this->setup->secret())->acceptJson()->timeout(20));
        } catch (ConnectionException) {
            throw new CannotCollect('Mailwright didn’t answer. Check its address.');
        }
        if ($answer->successful() || in_array($answer->status(), $fine, true)) {
            return $answer;
        }
        throw new CannotCollect(match ($answer->status()) {
            401 => 'Mailwright doesn’t know this key.',
            403 => 'This key may not read incoming mail. Give it the inbound:read permission in Mailwright.',
            404 => 'This Mailwright is too old for incoming mail: it takes version 1.7 or newer.',
            default => 'Mailwright said no (HTTP '.$answer->status().').',
        });
    }
}
