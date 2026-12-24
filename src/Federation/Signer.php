<?php

namespace Forumwright\Federation;

use RuntimeException;

/**
 * HTTP Signatures (draft-cavage, rsa-sha256), what Mastodon and the rest expect: (request-target), host, date, and
 * for a body its SHA-256 digest. Ported from ernestdefoe/federation.
 */
final class Signer
{
    public function __construct(private readonly Keys $keys, private readonly Fed $fed) {}

    /**
     * @param  array{0: string, 1: int}  $owner  [type, id] of the signing actor
     * @return array<string, string>
     */
    public function headers(array $owner, string $method, string $url, ?string $body = null): array
    {
        $date = gmdate('D, d M Y H:i:s').' GMT';
        $host = (string) parse_url($url, PHP_URL_HOST);
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/').(($q = parse_url($url, PHP_URL_QUERY)) ? '?'.$q : '');
        $headers = ['Host' => $host, 'Date' => $date];
        $signed = ['(request-target)', 'host', 'date'];
        $lines = ['(request-target): '.strtolower($method).' '.$path, 'host: '.$host, 'date: '.$date];
        if ($body !== null) {
            $digest = 'SHA-256='.base64_encode(hash('sha256', $body, true));
            $headers['Digest'] = $digest;
            $headers['Content-Type'] = Fed::CTYPE;
            $signed[] = 'digest';
            $lines[] = 'digest: '.$digest;
        }
        [$type, $id] = $owner;
        if (openssl_sign(implode("\n", $lines), $sig, $this->keys->for($type, $id)['private'], OPENSSL_ALGO_SHA256) !== true) {
            throw new RuntimeException('Federation signing failed.');
        }
        $keyId = match ($type) {
            'user' => $this->fed->base().'/ap/users/'.$id,
            'group' => $this->fed->base().'/ap/groups/'.$id,
            default => $this->fed->siteUrl(),
        }.'#main-key';
        $headers['Signature'] = sprintf('keyId="%s",algorithm="rsa-sha256",headers="%s",signature="%s"', $keyId, implode(' ', $signed), base64_encode((string) $sig));

        return $headers;
    }
}
