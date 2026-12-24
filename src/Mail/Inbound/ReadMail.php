<?php

namespace Forumwright\Mail\Inbound;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\DateHeader;
use ZBateson\MailMimeParser\Header\HeaderConsts;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;

/** A raw email, as a mailbox keeps it, into what we need of it. */
final class ReadMail
{
    public const MAX_FILES = 10;

    /**
     * @param  string  $server  the name our mail server puts on its own checks; '' when it doesn't check
     * @param  (callable(string): bool)|null  $ours  is this an address discussions start at?
     * @param  string  $methods  what our mail server answers for, and $hops how low it writes that: our own test showed both
     */
    public static function raw(string $raw, string $server, ?string $to = null, ?callable $ours = null, string $methods = '', int $hops = 0): Arrived
    {
        $mail = (new MailMimeParser)->parse($raw, false);
        $from = self::sender($mail);
        $results = self::all($mail, 'Authentication-Results');
        $above = self::hops($mail);
        $check = SenderCheck::read($results, $server, $from, $methods, $above > $hops);
        $to = $to !== null && $to !== '' ? $to : self::addressedTo($mail, $ours);

        return new Arrived(
            to: Str::lower($to), from: $from, subject: trim(self::fit((string) $mail->getHeaderValue('Subject', ''), 1000)), text: self::text($mail),
            messageId: trim((string) (self::all($mail, 'Message-ID')[0] ?? '')), aligned: $check['aligned'], refused: $check['refused'],
            automatic: self::automatic(fn (string $name) => self::all($mail, $name)[0] ?? '', $from), files: self::files($mail), date: self::date($mail), checks: $results[0] ?? '',
            sure: $check['sure'], hops: $above,
        );
    }

    /**
     * Why a machine sent this, or null. An out-of-office answer that became a post would notify people, and be answered by
     * the next out-of-office. X-Auto-Response-Suppress isn't a sign: Exchange puts it on mail people type themselves.
     *
     * @param  callable(string): string  $header  the first header of that name
     */
    public static function automatic(callable $header, ?string $from): ?string
    {
        $get = fn (string $name) => Str::lower(trim($header($name)));

        return match (true) {
            ! in_array(trim((string) strtok($get('Auto-Submitted'), ';')), ['', 'no'], true) => 'auto-submitted',
            $get('Return-Path') === '<>', str_contains($get('Content-Type'), 'report-type=') => 'bounce',
            $get('List-Id') !== '', $get('List-Unsubscribe') !== '' => 'list',
            in_array($get('Precedence'), ['bulk', 'list', 'junk', 'auto_reply'], true) => 'precedence',
            $get('X-Autoreply') !== '', $get('X-Autorespond') !== '', $get('X-Vacation-Message') !== '' => 'auto-submitted',
            (bool) preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounces?)([+.-].*)?@/', Str::lower((string) $from)) => 'no-reply-sender',
            default => null,
        };
    }

    /** The one address in the one From header. Two of either is how a forged sender hides. */
    private static function sender(IMessage $mail): ?string
    {
        // Mail servers say nothing about a sender they can't make out, and they don't all read an odd line as we do.
        $plain = (string) preg_replace(['/"(?:[^"\\\\]|\\\\.)*+"/s', '/\([^()]*+\)/'], '', trim(self::all($mail, 'From')[0] ?? ''));
        if (! preg_match('/^[^@<>,:;"()]*+<\s*+[^\s@<>,:;"()]++@[^\s@<>,:;"()]++\s*+>$|^[^\s@<>,:;"()]++@[^\s@<>,:;"()]++$/', trim($plain))) {
            return null;
        }
        $headers = array_values($mail->getAllHeadersByName('From'));
        $addresses = count($headers) === 1 && $headers[0] instanceof AddressHeader ? $headers[0]->getAddresses() : [];
        $email = count($addresses) === 1 ? Str::lower(trim($addresses[0]->getEmail())) : '';

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
    }

    /** The "Received" lines above the first Authentication-Results. */
    private static function hops(IMessage $mail): int
    {
        $hops = 0;
        foreach ($mail->getRawHeaders() as [$name]) {
            if (strcasecmp(trim($name), 'Authentication-Results') === 0) {
                break;
            }
            $hops += (int) (strcasecmp(trim($name), 'Received') === 0);
        }

        return $hops;
    }

    private static function text(IMessage $mail): string
    {
        $text = (string) $mail->getTextContent();

        return trim($text) !== '' ? self::fit($text) : self::fromHtml((string) $mail->getHtmlContent());
    }

    /** Far more than anyone types, and little enough to look through quickly. What isn't text in it is made so. */
    public static function fit(string $text, int $most = 200_000): string
    {
        return mb_scrub(mb_strcut($text, 0, $most, 'UTF-8'), 'UTF-8');
    }

    /**
     * Everything a mail app quotes is left out here, while its tags still say so. Walked through once from start to end: a
     * pattern that looks back can be kept busy for minutes by one odd email.
     */
    public static function fromHtml(string $html): string
    {
        $out = '';
        $hidden = null; // inside a tag whose content nobody sees
        $quoted = null; // inside a quote: the tag that began it, and how many of those are open
        $depth = 0;
        foreach (preg_split('/(<[^<>]*>)/', self::withoutComments(self::fit($html, 2_000_000)), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            if (! preg_match('/^<(\/?)([a-z][a-z0-9]*)/i', $piece, $m)) {
                $out .= $hidden === null && $quoted === null && ! str_starts_with($piece, '<!') ? strtr($piece, "\r\n", '  ') : '';

                continue;
            }
            [$closes, $tag] = [$m[1] === '/', strtolower($m[2])];
            if ($hidden !== null) {
                $hidden = $closes && $tag === $hidden ? null : $hidden;
            } elseif (! $closes && in_array($tag, ['style', 'script', 'title'], true)) {
                $hidden = str_ends_with($piece, '/>') ? null : $tag;
            } elseif ($quoted !== null) {
                $depth += $tag !== $quoted ? 0 : ($closes ? -1 : 1);
                $quoted = $depth > 0 ? $quoted : null;
            } elseif (! $closes && $tag === 'div' && preg_match('/divRplyFwdMsg|appendonsend/i', $piece)) {
                break; // Outlook doesn't close it before the quote ends
            } elseif (! $closes && ($tag === 'blockquote' || ($tag === 'div' && stripos($piece, 'gmail_quote') !== false))) {
                [$quoted, $depth] = [$tag, 1];
                $out .= "\n".ReplyText::QUOTE."\n>\n";
            } elseif ($tag === 'br') {
                $out .= "\n";
            } elseif ($closes && in_array($tag, ['p', 'div', 'li', 'tr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
                $out .= "\n\n";
            }
        }

        return self::fit(html_entity_decode($out, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function withoutComments(string $html): string
    {
        $out = '';
        $at = 0;
        while (($open = strpos($html, '<!--', $at)) !== false) {
            $out .= substr($html, $at, $open - $at);
            $end = strpos($html, '-->', $open);
            if ($end === false) {
                return $out;
            }
            $at = $end + 3;
        }

        return $out.substr($html, $at);
    }

    /** @return list<array{string, string}> every header, in order */
    public static function headers(string $raw): array
    {
        $top = (string) preg_split('/\r?\n\r?\n/', $raw, 2)[0];
        preg_match_all('/^([!-9;-~]+)[ \t]*:[ \t]*(.*)$/m', (string) preg_replace('/\r?\n[ \t]+/', ' ', $top), $m, PREG_SET_ORDER);

        return array_map(fn (array $h) => [$h[1], trim($h[2])], $m);
    }

    /** @return list<array{name: string, type: string, bytes: string}> */
    private static function files(IMessage $mail): array
    {
        $out = [];
        foreach ($mail->getAllAttachmentParts() as $part) {
            if (count($out) < self::MAX_FILES && str_starts_with(Str::lower($part->getContentType()), 'image/')) {
                $out[] = ['name' => (string) $part->getFilename(), 'type' => Str::lower($part->getContentType()), 'bytes' => (string) $part->getBinaryContentStream()?->getContents()];
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function all(IMessage $mail, string $name): array
    {
        return array_values(array_map(fn ($h) => trim((string) preg_replace('/\s+/', ' ', (string) $h->getRawValue())), $mail->getAllHeadersByName($name)));
    }

    /**
     * Where it was delivered. Our mail server writes that on top (a sender can add their own further down, so only the first
     * counts). A mailbox that also gets mail for other addresses keeps only its own name there: then a reply address or a
     * recipient in the email itself will do. A reply address is a secret, so wherever it stands, its holder wrote it.
     * The address discussions start at is often another name for the same mailbox.
     *
     * @param  (callable(string): bool)|null  $ours
     */
    private static function addressedTo(IMessage $mail, ?callable $ours): string
    {
        $seen = [self::all($mail, 'X-Original-To')[0] ?? '', self::all($mail, 'Delivered-To')[0] ?? ''];
        foreach ([HeaderConsts::TO, HeaderConsts::CC] as $name) {
            $header = $mail->getHeader($name);
            foreach ($header instanceof AddressHeader ? $header->getAddresses() : [] as $address) {
                $seen[] = $address->getEmail();
            }
        }
        $seen = array_values(array_filter(array_map(fn (string $a) => trim($a, '<> '), $seen)));
        $secret = array_values(array_filter($seen, fn (string $a) => (bool) preg_match('/\+[a-z2-7]{26}@/i', $a)));

        $start = $ours === null ? [] : array_values(array_filter($seen, $ours));

        return $secret[0] ?? $start[0] ?? $seen[0] ?? '';
    }

    private static function date(IMessage $mail): ?CarbonImmutable
    {
        $header = $mail->getHeader('Date');
        $at = $header instanceof DateHeader ? $header->getDateTime() : null;

        return $at === null ? null : CarbonImmutable::instance($at);
    }
}
