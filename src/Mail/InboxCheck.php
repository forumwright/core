<?php

namespace Forumwright\Mail;

use Illuminate\Support\Carbon;

/**
 * "Will it reach the inbox?": the three records mail apps look for on the From address's domain, in plain words,
 * with exactly what to add when one is missing. It says so when it can't tell, instead of guessing.
 *
 * @phpstan-import-type Setup from MailSetup
 *
 * @phpstan-type Row array{key: string, name: string, state: string, text: string, record?: array{type: string, name: string, value: string}|null}
 */
final class InboxCheck
{
    /** Mail providers people have their own address at: their records aren't ours to change. */
    private const PERSONAL = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com', 'me.com', 'aol.com', 'gmx.com', 'gmx.de', 'gmx.net', 'web.de', 'proton.me', 'protonmail.com', 'mail.com', 'zoho.com', 'yandex.com'];

    /** What to include for servers that send from many addresses. */
    private const INCLUDES = ['gmail.com' => '_spf.google.com', 'google.com' => '_spf.google.com', 'office365.com' => 'spf.protection.outlook.com', 'outlook.com' => 'spf.protection.outlook.com', 'zoho.com' => 'zoho.com', 'zoho.eu' => 'zoho.eu',
        'messagingengine.com' => 'spf.messagingengine.com', 'sendgrid.net' => 'sendgrid.net', 'brevo.com' => 'spf.brevo.com', 'mailgun.org' => 'mailgun.org', 'migadu.com' => 'spf.migadu.com', 'protonmail.ch' => '_spf.protonmail.ch'];

    private const SELECTORS = ['default', 'dkim', 'mail', 'google', 'selector1', 'selector2', 'k1', 'k2', 's1', 's2', 'smtp', 'mx', 'zoho', 'fm1', 'key1', 'protonmail', 'mailo', 'pic', 'mg', 'x'];

    private int $lookups = 0;

    public function __construct(private readonly Dns $dns) {}

    /**
     * @param  Setup  $setup
     * @return array{domain: string, rows: list<Row>, note: ?string}
     */
    public function run(array $setup): array
    {
        $domain = strtolower((string) substr((string) strrchr($setup['from_address'], '@'), 1));
        if ($domain === '') {
            return ['domain' => '', 'rows' => [], 'note' => 'Pick a From address first.'];
        }
        if (in_array($domain, self::PERSONAL, true)) {
            return ['domain' => $domain, 'rows' => [], 'note' => 'Your emails come from a '.$domain.' address. Its records belong to '.$domain.', so there’s nothing to check here. An address on your own domain looks better, and more of your mail gets through.'];
        }
        if (! $this->dns->exists($domain)) {
            return ['domain' => $domain, 'rows' => [], 'note' => 'We couldn’t look up '.$domain.' from this server. Check the spelling of the From address, or ask your host whether PHP may use DNS.'];
        }

        return ['domain' => $domain, 'rows' => [$this->spf($setup, $domain), $this->dkim($setup, $domain), $this->dmarc($setup, $domain)], 'note' => null];
    }

    /**
     * @param  Setup  $setup
     * @return Row
     */
    private function spf(array $setup, string $domain): array
    {
        $name = MailSetup::SERVICES[$setup['service']][0];
        if (in_array($setup['service'], ['postmark', 'ses'], true)) {
            return $this->row('spf', 'good', $name.' sends with its own return address, so your domain needs no record for it.');
        }
        // Mailgun signs its return address with the domain in the username (often mg.your-site.com).
        if ($setup['service'] === 'mailgun' && str_contains($setup['username'], '@')) {
            $domain = strtolower(substr((string) strrchr($setup['username'], '@'), 1));
        }
        $host = $setup['service'] === 'mailwright' ? (string) parse_url($setup['host'], PHP_URL_HOST) : $setup['host'];
        $include = $setup['service'] === 'mailgun' ? 'mailgun.org' : $this->includeFor($host);
        $record = $this->spfRecord($domain);
        $label = $setup['service'] === 'smtp' ? $host : $name;
        if ($record === null) {
            return $this->row('spf', 'add', 'Nothing published yet. It says which servers may send for '.$domain.'.', ['type' => 'TXT', 'name' => $domain, 'value' => $include ? 'v=spf1 include:'.$include.' ~all' : 'v=spf1 a mx a:'.$host.' ~all']);
        }
        $this->lookups = 0;
        $listed = $include !== null && $this->includes($domain, $include, 0);
        if (! $listed) {
            foreach ($this->dns->ips($host) as $ip) {
                $this->lookups = 0;
                if ($this->allows($domain, $ip, 0)) {
                    $listed = true;
                    break;
                }
            }
        }
        if ($listed) {
            return $this->row('spf', 'good', $label.' may send for '.$domain.'.');
        }
        $add = $include ? 'include:'.$include : 'a:'.$host;

        return $this->row('spf', 'check', 'There’s a record, but '.$label.' isn’t in it. If your mail leaves through another server, that can be fine: your host knows. Otherwise change it to this.',
            ['type' => 'TXT', 'name' => $domain, 'value' => (string) preg_replace('/^v=spf1\b/i', 'v=spf1 '.$add, $record)]);
    }

    /**
     * @param  Setup  $setup
     * @return Row
     */
    private function dkim(array $setup, string $domain): array
    {
        $tried = array_values(array_unique(array_filter([$setup['selector'], ...$this->likely($setup['service'])])));
        foreach ($tried as $selector) {
            foreach ($this->dns->txt($selector.'._domainkey.'.$domain) as $txt) {
                if (preg_match('/(^|;)\s*p=\s*([A-Za-z0-9+\/=]?)/', $txt, $m) && $m[2] !== '') {
                    return $this->row('dkim', 'good', 'The key that signs your mail is published ('.$selector.').');
                }
            }
        }
        if ($setup['selector'] !== '') {
            return $this->row('dkim', 'add', 'There’s no key at '.$setup['selector'].'._domainkey.'.$domain.'. Add the record your mail service shows you, or check the name.');
        }

        return $this->row('dkim', 'ask', 'We can’t see this one without its name. Your mail service shows it with your domain’s records: the part before “._domainkey”.');
    }

    /**
     * @param  Setup  $setup
     * @return Row
     */
    private function dmarc(array $setup, string $domain): array
    {
        // A subdomain follows its parent's record when it has none of its own.
        for ($d = $domain; substr_count($d, '.') >= 1; $d = substr($d, strpos($d, '.') + 1)) {
            foreach ($this->dns->txt('_dmarc.'.$d) as $txt) {
                if (preg_match('/^v=DMARC1\b/i', trim($txt))) {
                    $p = preg_match('/;\s*p=\s*(none|quarantine|reject)/i', $txt, $m) ? strtolower($m[1]) : 'none';

                    return $this->row('dmarc', 'good', match ($p) {
                        'reject' => 'Mail that only pretends to be from '.$d.' is refused.',
                        'quarantine' => 'Mail that only pretends to be from '.$d.' goes to spam.',
                        default => 'Published for '.$d.'. That’s what Gmail and Yahoo ask for.',
                    });
                }
            }
        }

        return $this->row('dmarc', 'add', 'Nothing published yet. Gmail and Yahoo ask for it from busy senders.', ['type' => 'TXT', 'name' => '_dmarc.'.$domain, 'value' => 'v=DMARC1; p=none; rua=mailto:'.$setup['from_address']]);
    }

    /**
     * @param  array{type: string, name: string, value: string}|null  $record
     * @return Row
     */
    private function row(string $key, string $state, string $text, ?array $record = null): array
    {
        return ['key' => $key, 'name' => strtoupper($key), 'state' => $state, 'text' => $text, 'record' => $record];
    }

    /** @return list<string> */
    private function likely(string $service): array
    {
        if ($service !== 'mailwright') {
            return self::SELECTORS;
        }

        // Mailwright names its keys after the month they were made.
        return array_map(fn (int $ago) => 'mw'.Carbon::now()->startOfMonth()->subMonths($ago)->format('Ym').'r', range(0, 23));
    }

    private function includeFor(string $host): ?string
    {
        foreach (self::INCLUDES as $end => $include) {
            if ($host === $end || str_ends_with($host, '.'.$end)) {
                return $include;
            }
        }

        return null;
    }

    private function spfRecord(string $domain): ?string
    {
        foreach ($this->dns->txt($domain) as $txt) {
            if (preg_match('/^v=spf1(\s|$)/i', trim($txt))) {
                return trim($txt);
            }
        }

        return null;
    }

    private function includes(string $domain, string $wanted, int $depth): bool
    {
        $record = $depth > 5 || ++$this->lookups > 10 ? null : $this->spfRecord($domain);
        foreach (preg_split('/\s+/', strtolower((string) $record)) ?: [] as $term) {
            if (preg_match('/^\+?(?:include:|redirect=)(.+)$/', $term, $m) && ($m[1] === $wanted || $this->includes($m[1], $wanted, $depth + 1))) {
                return true;
            }
        }

        return false;
    }

    /** Would this record let this address send? Enough of RFC 7208 for a yes; at most ten lookups, like a mail server. */
    private function allows(string $domain, string $ip, int $depth): bool
    {
        $record = $depth > 5 || ++$this->lookups > 10 ? null : $this->spfRecord($domain);
        foreach (array_slice(preg_split('/\s+/', strtolower((string) $record)) ?: [], 1) as $term) {
            if (! preg_match('/^\+?(ip4|ip6|a|mx|include|redirect)(?:[:=]([^\/\s]+(?::[^\/\s]*)*))?(?:\/(\d+))?(?:\/\/(\d+))?$/', $term, $m)) {
                continue;
            }
            $arg = ($m[2] ?? '') !== '' ? $m[2] : $domain;
            $bits = str_contains($ip, ':') && $m[1] !== 'ip6' ? ($m[4] ?? '') : ($m[3] ?? '');
            $yes = match ($m[1]) {
                'ip4', 'ip6' => self::within($ip, $arg, $bits),
                'a' => collect($this->dns->ips($arg))->contains(fn (string $a) => self::within($ip, $a, $bits)),
                'mx' => collect($this->dns->mx($arg))->take(10)->contains(fn (string $h) => collect($this->dns->ips($h))->contains(fn (string $a) => self::within($ip, $a, $bits))),
                default => $this->allows($arg, $ip, $depth + 1),
            };
            if ($yes) {
                return true;
            }
        }

        return false;
    }

    private static function within(string $ip, string $net, string $bits): bool
    {
        $a = @inet_pton($ip);
        $b = @inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $n = $bits === '' ? strlen($a) * 8 : min((int) $bits, strlen($a) * 8);
        $whole = intdiv($n, 8);
        if (substr($a, 0, $whole) !== substr($b, 0, $whole)) {
            return false;
        }
        $rest = $n % 8;

        return $rest === 0 || (ord($a[$whole]) >> (8 - $rest)) === (ord($b[$whole]) >> (8 - $rest));
    }
}
