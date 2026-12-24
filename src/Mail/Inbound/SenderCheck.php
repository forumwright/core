<?php

namespace Forumwright\Mail\Inbound;

use Illuminate\Support\Str;

/**
 * Did this email really come from the address it shows? Our mail server already checked: it writes what it found in an
 * Authentication-Results header (RFC 8601). Anyone can write that header too, and not every server says something about
 * every email: what a sender wrote is then the first one. So we go by what our own test showed us:
 *
 * - only the FIRST header counts, with that server's name, and no lower in the email than our test had it. A server puts
 *   its "Received" line above everything a sender wrote.
 * - a server that checks DMARC has an answer to it in that same header.
 * - of a server that doesn't, only the kinds of answer it gave our test count, and they're never "sure": enough for a
 *   reply, whose address is a secret, and not to start a discussion in someone's name.
 */
final class SenderCheck
{
    /** "2048-bit key", "sender IP is 1.2.3.4", "p=none sp=none": nothing in it comes from the sender. */
    private const REMARK = '/^(\d+-bit( [\w-]+)?( key)?(; ?[\w -]+)?|good signature|sender IP is [\da-f.:]+|\w+=\w+( \w+=\w+)*)$/i';

    /**
     * @param  list<string>  $results  the Authentication-Results headers, top one first
     * @param  string  $methods  what this server answered in our own test: "spf dkim dmarc"
     * @param  bool  $low  the first one stands lower than it did there
     * @return array{aligned: bool, refused: bool, sure: bool}
     */
    public static function read(array $results, string $server, ?string $from, string $methods, bool $low = false): array
    {
        $no = ['aligned' => false, 'refused' => false, 'sure' => false];
        $dmarc = str_contains($methods, 'dmarc');
        $domain = $from === null ? '' : Str::lower(Str::afterLast($from, '@'));
        if ($server === '' || $domain === '' || $results === [] || $low) {
            return $no;
        }
        $parts = self::parts($results[0]);
        $name = Str::lower((string) strtok((string) (array_shift($parts)[0] ?? ''), " \t"));
        if ($dmarc ? self::alike($name) !== self::alike($server) || ! str_contains(self::methods($results[0]), 'dmarc') : $name !== Str::lower($server)) {
            return $no;
        }
        $aligned = $refused = $failed = false;
        $seen = [];
        foreach ($parts as [$part, $doubtful]) {
            if (! preg_match('/^(spf|dkim|dmarc)\s*=\s*([a-z]+)\b(.*)$/is', $part, $m)) {
                continue;
            }
            [$method, $result] = [Str::lower($m[1]), Str::lower($m[2])];
            // A mail can carry several signatures, and SPF is asked about the greeting too. Any other answer given twice
            // isn't our mail server's.
            $about = $method === 'spf' && self::property($m[3], 'smtp.mailfrom') === '' && self::property($m[3], 'smtp.helo') !== '' ? 'helo' : $method;
            if ($method !== 'dkim' && isset($seen[$about])) {
                return $no;
            }
            $seen[$about] = true;
            if ($method === 'dmarc') {
                $about = self::property($m[3], 'header.from');
                $aligned = $aligned || ($dmarc && $result === 'pass' && $about === $domain);
                $failed = $result === 'fail';
                $refused = $failed && ! self::policyNone($results[0]);
            } elseif ($result === 'pass' && ! $doubtful && str_contains($methods, $method)) {
                $who = $method === 'spf' ? Str::afterLast(self::property($m[3], 'smtp.mailfrom'), '@') : self::property($m[3], 'header.d');
                $who = $who === '' && $method === 'dkim' ? Str::afterLast(self::property($m[3], 'header.i'), '@') : $who;
                $aligned = $aligned || self::sameOwner($who, $domain);
            }
        }

        return ['aligned' => $aligned && ! $failed, 'refused' => $refused, 'sure' => $dmarc];
    }

    /**
     * The same domain, or one inside the other (bounce.example.com for example.com). Two subdomains side by side don't
     * count: without the list of public suffixes we can't tell example.com from co.uk.
     */
    public static function sameOwner(string $a, string $b): bool
    {
        [$a, $b] = [trim(Str::lower($a), '. '), trim(Str::lower($b), '. ')];
        if (! str_contains($a, '.') || ! str_contains($b, '.')) {
            return false;
        }

        return $a === $b || str_ends_with($a, '.'.$b) || str_ends_with($b, '.'.$a);
    }

    /** Big services check on many machines: mx3.example.com and mx12.example.com are the same service. */
    private static function alike(string $server): string
    {
        [$machine, $rest] = [Str::before(Str::lower($server), '.'), Str::after($server, '.')];

        return preg_replace('/\d+/', '#', $machine).'.'.Str::lower($rest);
    }

    /** What it answers for, whatever the answer: "spf dkim dmarc". */
    public static function methods(string $header): string
    {
        $all = self::parts($header);

        return implode(' ', array_filter(['spf', 'dkim', 'dmarc'], fn (string $method) => array_filter($all, fn (array $part) => (bool) preg_match('/^'.$method.'\s*=/i', $part[0])) !== []));
    }

    /** The name our mail server signs its results with, from an email we know is genuine. */
    public static function serverOf(string $header): string
    {
        $name = Str::lower((string) strtok((string) (self::parts($header)[0][0] ?? ''), " \t"));

        return preg_match('/^[a-z0-9][a-z0-9._-]{2,252}$/', $name) ? $name : '';
    }

    /**
     * The header without comments, cut at the semicolons outside quotes. Empty when it's odd: mail servers don't write quotes
     * into comments themselves, a sender's address with quotes in it does, to get out of the comment.
     *
     * A comment can also repeat the sender's address or greeting, and a careless server lets either one end the comment. So
     * what comes after the first comment that isn't a plain remark of the server's own is doubtful: only DMARC still counts
     * there, from a server that checks it, because a made-up answer is then the second one.
     *
     * @return list<array{string, bool}> each part, and whether it's doubtful
     */
    private static function parts(string $header): array
    {
        if (strlen($header) > 8192) {
            return [];
        }
        $out = [''];
        $doubtful = [false];
        $comment = '';
        $depth = 0;
        $quoted = false;
        for ($i = 0, $n = strlen($header); $i < $n; $i++) {
            $c = $header[$i];
            if ($depth > 0 && ($c === '\\' || $c === '"')) {
                return [];
            } elseif ($c === '\\' && $quoted) {
                $i++;
            } elseif ($c === '"') {
                $quoted = ! $quoted;
            } elseif (! $quoted && $c === '(') {
                $depth++;
                $comment = $depth === 1 ? '' : $comment.' ';
            } elseif (! $quoted && $c === ')') {
                if (--$depth < 0) {
                    return [];
                }
                if (! preg_match(self::REMARK, trim($comment))) {
                    $doubtful[count($out) - 1] = true;
                }
            } elseif ($depth === 0 && ! $quoted && $c === ';') {
                $out[] = '';
                $doubtful[] = end($doubtful);
            } elseif ($depth === 0) {
                // A quoted value can't smuggle in a second result: what would separate one is dropped.
                $out[count($out) - 1] .= $quoted && preg_match('/[\s=;]/', $c) ? '_' : $c;
            } else {
                $comment .= $c;
            }
        }

        return $quoted || $depth > 0 ? [] : array_map(fn (string $part, bool $d) => [trim($part), $d], $out, $doubtful);
    }

    private static function property(string $text, string $name): string
    {
        return preg_match_all('/(?:^|\s)'.preg_quote($name, '/').'\s*=\s*([^\s;]+)/i', $text, $m) === 1 ? Str::lower(trim($m[1][0], '<>')) : '';
    }

    /** "dmarc=fail (p=NONE …)" or policy.dmarc=none: the domain only watches, it doesn't ask for a refusal. */
    private static function policyNone(string $header): bool
    {
        return (bool) preg_match('/dmarc\s*=\s*fail[^;]*?\b(p|policy\.dmarc|policy)\s*=\s*none\b/is', $header);
    }
}
