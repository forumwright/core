<?php

namespace Forumwright\Federation;

use Illuminate\Support\Facades\Cache;

/**
 * Checks an incoming activity's HTTP Signature. Ported from ernestdefoe/federation (six audit passes): the signed
 * headers must include (request-target), host, date and digest; the digest must match the body; the date must be
 * within five minutes of when it arrived (not when the queue got to it); the key must belong to the actor it claims
 * (same origin, listed on the owner's document); and a signature is only accepted once.
 */
final class Verifier
{
    private const SKEW = 300;

    private const REQUIRED = ['(request-target)', 'host', 'date', 'digest'];

    public function __construct(private readonly Remote $remote) {}

    /**
     * @param  array<string, string>  $headers  lower-cased names
     * @param  string|null  $digest  of the body as it arrived, when we no longer have all of it
     * @return string|null the actor that signed it
     */
    public function verify(string $method, string $target, array $headers, string $body, int $receivedAt, ?string $digest = null): ?string
    {
        $p = [];
        preg_match_all('/(\w+)="([^"]*)"/', $headers['signature'] ?? '', $m, PREG_SET_ORDER);
        foreach ($m as $pair) {
            $p[$pair[1]] = $pair[2];
        }
        if (empty($p['keyId']) || empty($p['headers']) || empty($p['signature'])) {
            return null;
        }
        $signed = array_map('strtolower', preg_split('/\s+/', trim($p['headers'])) ?: []);
        foreach (self::REQUIRED as $r) {
            if (! in_array($r, $signed, true)) {
                return null;
            }
        }
        if (! hash_equals('SHA-256='.($digest ?? self::digest($body)), $headers['digest'] ?? '')) {
            return null;
        }
        $ts = strtotime($headers['date'] ?? '');
        if ($ts === false || abs($receivedAt - $ts) > self::SKEW) {
            return null;
        }
        $keyDoc = $this->remote->fetch($p['keyId']);
        $pem = $keyDoc['publicKey']['publicKeyPem'] ?? null;
        if (! is_string($pem)) {
            return null;
        }
        $lines = array_map(fn ($h) => $h === '(request-target)' ? '(request-target): '.strtolower($method).' '.$target : $h.': '.($headers[$h] ?? ''), $signed);
        if (openssl_verify(implode("\n", $lines), (string) base64_decode($p['signature'], true), $pem, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        $owner = $this->owner($p['keyId'], $keyDoc, $pem);
        // Each signature once: a replayed request is refused.
        if ($owner === null || ! Cache::add('fed:sig:'.sha1($p['keyId']."\n".$p['signature']), 1, 2 * self::SKEW)) {
            return null;
        }

        return $owner;
    }

    public static function digest(string $body): string
    {
        return base64_encode(hash('sha256', $body, true));
    }

    /** @param array<string, mixed> $keyDoc */
    private function owner(string $keyId, array $keyDoc, string $pem): ?string
    {
        $strip = static fn (string $u): string => trim(strtok($u, '#') ?: $u);
        $keyUrl = $strip($keyId);
        $owner = $strip((string) ($keyDoc['publicKey']['owner'] ?? $keyDoc['id'] ?? $keyUrl));
        if ($owner === '' || ! self::sameOrigin($owner, $keyUrl)) {
            return null;
        }
        if (strcasecmp($owner, $keyUrl) === 0 && strcasecmp($strip((string) ($keyDoc['id'] ?? $keyUrl)), $owner) === 0) {
            return $owner;
        }
        $ownerDoc = $owner === $keyUrl ? $keyDoc : $this->remote->fetch($owner);
        if (! is_array($ownerDoc) || strcasecmp($strip((string) ($ownerDoc['id'] ?? '')), $owner) !== 0) {
            return null;
        }
        if (strcasecmp((string) ($ownerDoc['publicKey']['id'] ?? ''), $keyId) !== 0 || trim((string) ($ownerDoc['publicKey']['publicKeyPem'] ?? '')) !== trim($pem)) {
            return null;
        }

        return $owner;
    }

    private static function sameOrigin(string $a, string $b): bool
    {
        $x = parse_url($a);
        $y = parse_url($b);
        if (! is_array($x) || ! is_array($y) || empty($x['host']) || empty($y['host'])) {
            return false;
        }

        return strtolower($x['scheme'] ?? '') === strtolower($y['scheme'] ?? '') && strtolower($x['host']) === strtolower($y['host']) && ($x['port'] ?? null) === ($y['port'] ?? null);
    }
}
