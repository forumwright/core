<?php

namespace Forumwright\Mail\Inbound;

/**
 * What somebody typed, out of an email that also quotes everything before it. The marker line we put in our own emails is
 * looked for first; the rest are how mail apps introduce the message being answered.
 */
final class ReplyText
{
    /** Anchored to whole lines, so "as I wrote: see above" in a sentence never cuts a reply short. */
    private const QUOTED = [
        '/\A[ \t]*On .{6,160}\n?.{0,120}\bwrote:[ \t]*$/imu',
        '/\A[ \t]*Am .{6,160}\n?.{0,120}\bschrieb\b.{0,120}:[ \t]*$/imu',
        '/\A[ \t]*Le .{6,160}\n?.{0,120}\ba écrit[ \t]*:[ \t]*$/imu',
        '/\A[ \t]*El .{6,160}\n?.{0,120}\bescribió:[ \t]*$/imu',
        '/\A[ \t]*Il .{6,160}\n?.{0,120}\bha scritto:[ \t]*$/imu',
        '/\A[ \t]*Op .{6,160}\n?.{0,120}\bschreef\b.{0,120}:[ \t]*$/imu',
        '/\A[ \t]*Em .{6,160}\n?.{0,120}\bescreveu:[ \t]*$/imu',
        '/\A-{2,}[ \t]*(Original Message|Forwarded message|Ursprüngliche Nachricht|Message d.origine|Mensaje original)[ \t]*-{2,}[ \t]*$/imu',
        '/\A_{10,}[ \t]*$/m',
        '/\A[ \t]*\*?(From|Von|De|Da|Van):\*?[ \t].{1,200}\n[ \t]*\*?(Sent|Date|Gesendet|Datum|Envoyé|Enviado|Fecha|Inviato|Data|Verzonden):\*?[ \t]/imu',
    ];

    private const SIGNED = [
        '/\A--[ \t]?$/m',
        '/\A[ \t]*(Sent from my|Sent via|Get Outlook for|Von meinem|Envoyé de mon|Enviado desde mi|Inviato da) .{1,60}$/imu',
    ];

    /** Longer than any line a mail app writes above a quote. */
    private const LINE = 400;

    /** The addresses replies go to, whatever the mailbox is called. */
    private const OURS = '/\+[a-z2-7]{26}@/i';

    public static function typed(string $text, string $marker = ''): string
    {
        return self::read($text, $marker)['text'];
    }

    /**
     * What stands above the quote, or below it when nothing does. With both, "more" is the second: only its writer knows
     * whether that belongs to the answer.
     *
     * @return array{text: string, more: string}
     */
    public static function read(string $text, string $marker = ''): array
    {
        $text = ReadMail::fit(str_replace(["\r\n", "\r", "\u{00a0}", "\u{200b}"], ["\n", "\n", ' ', ''], ReadMail::fit($text)));
        $all = explode("\n", $text);
        $marked = $marker === '' ? [] : array_filter($all, fn (string $line) => str_contains($line, $marker));
        $lines = $marked === [] ? $all : array_slice($all, 0, (int) array_key_first($marked));
        $lines = self::before(self::aboveOurs($lines, $marked !== []), self::QUOTED);
        $rest = array_slice($all, count($lines));
        // The quote at the end goes; a quoted line answered underneath stays, or the answer makes no sense.
        while ($lines !== [] && (($last = ltrim(end($lines), " \t")) === '' || $last[0] === '>')) {
            array_pop($lines);
        }
        $above = self::tidy($lines);
        // Our own words without a ">" in front: this mail app doesn't mark what it quotes, so there's no telling it apart.
        $plain = array_filter($marked, fn (string $line) => ! str_starts_with(ltrim($line, " \t"), '>')) !== [];
        $below = $plain ? '' : self::below($above === '' ? $all : $rest);

        return $above === '' ? ['text' => $below, 'more' => ''] : ['text' => $above, 'more' => $below];
    }

    /** Would it put an address on the site that's nobody else's business? Theirs, or the one their answers go to. */
    public static function tells(string $text, string $email): bool
    {
        return stripos($text, $email) !== false || preg_match(self::OURS, $text) === 1;
    }

    /**
     * Mail apps introduce a quote in every language there is. When the email does quote ours, a few lines like "Von: …" with
     * an address among them are that introduction, and so is a line with our reply address.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function aboveOurs(array $lines, bool $quotes): array
    {
        $from = null;
        $address = false;
        foreach ($lines as $i => $line) {
            if (strlen($line) > self::LINE) {
                $from = null;
            } elseif (preg_match(self::OURS, $line) || (str_ends_with(rtrim($line), '<') && preg_match(self::OURS, mb_strcut($lines[$i + 1] ?? '', 0, self::LINE, 'UTF-8')))) {
                return array_slice($lines, 0, $from ?? $i);
            } elseif ($quotes && preg_match('/^[ \t]*\*?\p{L}[\p{L}\p{M} .\'-]{0,30}\*?[ \t]?[:：]/u', $line)) {
                $address = str_contains($line, '@') || ($from !== null && $address);
                $from ??= $i;
                if ($address && $i > $from) {
                    return array_slice($lines, 0, $from);
                }
            } else {
                $from = null;
            }
        }

        return $lines;
    }

    /**
     * What isn't quoted, from the first quoted line on.
     *
     * @param  list<string>  $lines
     */
    private static function below(array $lines): string
    {
        $out = [];
        $quotes = 0;
        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line, " \t"), '>')) {
                $quotes++;
                $out[] = '';
            } elseif ($quotes > 0) {
                $out[] = $line === self::QUOTE ? '' : $line;
            }
        }

        return self::tidy($out);
    }

    /** How a quote in an HTML email comes to us. */
    public const QUOTE = '____________________';

    /**
     * Without a signature, and without the address in our emails that stops them (some mail services rewrite it): that one is
     * only for who got it.
     *
     * @param  list<string>  $lines
     */
    private static function tidy(array $lines): string
    {
        $lines = array_filter(self::before($lines, self::SIGNED), fn (string $line) => ! preg_match('~notifications(?:/|%2F)stop(?:/|%2F)|signature(?:=|%3D)[0-9a-f]{8}~i', $line));
        $lines = array_values($lines);
        for ($i = 0; isset($lines[$i]) && trim($lines[$i], "> \t") === ''; $i++); // where a quote was
        $lines = array_slice($lines, $i);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", array_map(fn (string $line) => rtrim($line, " \t"), $lines))));
    }

    /** The post it becomes: paragraphs, line breaks, links and quotes. Everything typed stays text, whatever it looks like. */
    public static function html(string $text): string
    {
        $runs = []; // of quoted or unquoted lines
        foreach (explode("\n", $text) as $line) {
            $quote = str_starts_with(ltrim($line, " \t"), '>');
            if ($runs === [] || $runs[count($runs) - 1][0] !== $quote) {
                $runs[] = [$quote, []];
            }
            $runs[count($runs) - 1][1][] = $quote ? ltrim($line, "> \t") : $line;
        }
        $out = '';
        foreach ($runs as [$quote, $lines]) {
            $html = self::paragraphs(implode("\n", $lines));
            $out .= $quote && $html !== '' ? '<blockquote>'.$html.'</blockquote>' : $html;
        }

        return $out;
    }

    private static function paragraphs(string $text): string
    {
        $blocks = array_filter(array_map(trim(...), preg_split('/\n\s*\n/u', $text) ?: []), fn (string $b) => $b !== '');

        return implode('', array_map(fn (string $b) => '<p>'.str_replace("\n", '<br>', self::links($b)).'</p>', $blocks));
    }

    /** Addresses become links; every piece is escaped on its own, so "<https://…>" keeps its brackets out of the link. */
    private static function links(string $text): string
    {
        $parts = preg_split('~(\bhttps?://[^\s<>"\']*[^\s<>"\'.,;:!?)\]])~iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        return implode('', array_map(fn (string $p, int $i) => $i % 2 === 1 ? '<a href="'.e($p).'">'.e($p).'</a>' : e($p), $parts, array_keys($parts)));
    }

    /**
     * The lines before the first one a pattern knows. Each looks at one line and the next.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private static function before(array $lines, array $patterns): array
    {
        foreach ($lines as $i => $line) {
            if (strlen($line) > self::LINE) {
                continue;
            }
            $two = $line."\n".mb_strcut($lines[$i + 1] ?? '', 0, self::LINE, 'UTF-8');
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $two)) {
                    return array_slice($lines, 0, $i);
                }
            }
        }

        return $lines;
    }
}
