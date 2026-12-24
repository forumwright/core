<?php

namespace Forumwright\Mail\Inbound;

use Illuminate\Support\Str;

/**
 * Mail a sending service hands over. Each tells us in its own way whether the sender is real. Postmark and Mailgun write it
 * into headers of the email, where a sender can write too. So one counts only when our own test showed that the service adds
 * it ($checks), and more than one of a kind counts as none.
 */
final class HandedOver
{
    /** @param array<string, mixed> $d */
    public static function postmark(array $d, string $checks): Arrived
    {
        /** @var list<array{string, string}> $headers */
        $headers = array_values(array_map(fn ($h) => [(string) data_get($h, 'Name'), (string) data_get($h, 'Value')], array_filter((array) ($d['Headers'] ?? []), is_array(...))));
        $from = self::email(data_get($d, 'FromFull.Email'));
        $spf = self::only($headers, 'Received-SPF');
        $files = [];
        foreach ((array) ($d['Attachments'] ?? []) as $a) {
            if (count($files) < ReadMail::MAX_FILES && str_starts_with((string) data_get($a, 'ContentType'), 'image/')) {
                $files[] = ['name' => (string) data_get($a, 'Name'), 'type' => Str::before((string) data_get($a, 'ContentType'), ';'), 'bytes' => (string) base64_decode((string) data_get($a, 'Content'), true)];
            }
        }
        $text = (string) ($d['TextBody'] ?? '');

        return new Arrived(
            to: Str::lower(trim((string) ($d['OriginalRecipient'] ?? ''))), from: $from, subject: (string) ($d['Subject'] ?? ''), text: trim($text) !== '' ? ReadMail::fit($text) : ReadMail::fromHtml((string) ($d['HtmlBody'] ?? '')),
            messageId: self::first($headers, 'Message-ID') ?: (string) ($d['MessageID'] ?? ''), aligned: str_contains($checks, 'spf') && $from !== null && SenderCheck::sameOwner(self::passedSpf($spf), Str::afterLast($from, '@')),
            automatic: ReadMail::automatic(fn (string $name) => self::first($headers, $name), $from), junk: (bool) preg_match('/^yes/i', self::first($headers, 'X-Spam-Status')), files: $files, checks: self::first($headers, 'Received-SPF') === '' ? '' : 'spf',
        );
    }

    /** @param array<string, mixed> $d with the email as it came (body-mime) */
    public static function mailgun(array $d, string $checks): ?Arrived
    {
        $raw = $d['body-mime'] ?? null;
        if (! is_string($raw) || $raw === '') {
            return null;
        }
        $headers = ReadMail::headers($raw);
        $mail = ReadMail::raw($raw, '', self::text($d['recipient'] ?? ''));
        $domain = Str::afterLast((string) $mail->from, '@');
        $pass = fn (string $name) => Str::lower(self::only($headers, $name)) === 'pass';
        $signer = self::signer($headers);

        return $mail->checked(
            aligned: $mail->from !== null && ((str_contains($checks, 'spf') && $pass('X-Mailgun-Spf') && SenderCheck::sameOwner(Str::afterLast(self::text($d['sender'] ?? ''), '@'), $domain)) || (str_contains($checks, 'dkim') && $pass('X-Mailgun-Dkim-Check-Result') && SenderCheck::sameOwner($signer, $domain))),
            refused: false, junk: Str::lower(self::first($headers, 'X-Mailgun-Sflag')) === 'yes', checks: trim((self::first($headers, 'X-Mailgun-Spf') === '' ? '' : 'spf ').(self::first($headers, 'X-Mailgun-Dkim-Check-Result') === '' ? '' : 'dkim')),
        );
    }

    /**
     * One for each address of ours it was sent to.
     *
     * @param  array<string, mixed>  $m  the message inside Amazon's notification
     * @return list<Arrived>
     */
    public static function ses(array $m): array
    {
        $raw = $m['content'] ?? null;
        if (! is_string($raw) || $raw === '') {
            return [];
        }
        // Base64 when the receipt rule says so. An email always has a colon on its first line, base64 never does.
        $raw = str_contains((string) strtok($raw, "\n"), ':') ? $raw : (string) base64_decode($raw, true);
        $says = fn (string $what) => (string) data_get($m, "receipt.{$what}Verdict.status");
        $out = [];
        foreach ((array) data_get($m, 'receipt.recipients') as $to) {
            $mail = ReadMail::raw($raw, '', self::text($to));
            $domain = Str::afterLast((string) $mail->from, '@');
            $signer = self::signer(ReadMail::headers($raw));
            $refused = $says('dmarc') === 'FAIL' && Str::lower((string) data_get($m, 'receipt.dmarcPolicy')) !== 'none';
            $out[] = $mail->checked(
                aligned: $mail->from !== null && $says('dmarc') !== 'FAIL' && ($says('dmarc') === 'PASS' || ($says('spf') === 'PASS' && SenderCheck::sameOwner(Str::afterLast((string) data_get($m, 'mail.source'), '@'), $domain)) || ($says('dkim') === 'PASS' && SenderCheck::sameOwner($signer, $domain))),
                refused: $refused, junk: $says('spam') === 'FAIL' || $says('virus') === 'FAIL',
            );
        }

        return $out;
    }

    /**
     * The domain a Received-SPF line passes: "Pass (why) identity=mailfrom; helo=…; envelope-from=ann@example.org; …". The
     * sender picks the name and the greeting in it, so only this plain shape counts: these parts, each once, and nothing else.
     */
    private static function passedSpf(string $line): string
    {
        if (! preg_match('/^pass\s+(?:\([^()"\\\\]*\)\s*)?([^()\\\\]+)$/i', $line, $m)) {
            return '';
        }
        $said = [];
        foreach (explode(';', rtrim($m[1], '; ')) as $part) {
            if (! preg_match('/^\s*(identity|client-ip|helo|envelope-from|receiver)=(?:"([^"\s]*)"|<([^<>"\s]*)>|([^<>"\s]*))\s*$/i', $part, $p) || isset($said[Str::lower($p[1])])) {
                return '';
            }
            $said[Str::lower($p[1])] = Str::lower($p[count($p) - 1]);
        }
        $by = ($said['identity'] ?? '') === 'mailfrom' ? $said['envelope-from'] ?? '' : '';

        return substr_count($by, '@') === 1 ? Str::afterLast($by, '@') : '';
    }

    /**
     * The domain that signed it, when there's one signature that names one.
     *
     * @param  list<array{string, string}>  $headers
     */
    private static function signer(array $headers): string
    {
        return preg_match_all('/(?:^|;)\s*d\s*=\s*([^;\s]+)/i', self::only($headers, 'DKIM-Signature'), $m) === 1 ? $m[1][0] : '';
    }

    /** @param list<array{string, string}> $headers */
    private static function first(array $headers, string $name): string
    {
        foreach ($headers as [$n, $v]) {
            if (strcasecmp($n, $name) === 0) {
                return trim($v);
            }
        }

        return '';
    }

    /**
     * The value when there's exactly one.
     *
     * @param  list<array{string, string}>  $headers
     */
    private static function only(array $headers, string $name): string
    {
        $all = array_filter($headers, fn (array $h) => strcasecmp($h[0], $name) === 0);

        return count($all) === 1 ? trim(reset($all)[1]) : '';
    }

    private static function email(mixed $v): ?string
    {
        $email = Str::lower(self::text($v));

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
    }

    private static function text(mixed $v): string
    {
        return is_string($v) ? trim($v) : '';
    }
}
