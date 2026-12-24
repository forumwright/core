<?php

namespace Forumwright\Mail\Inbound;

/**
 * The little of IMAP it takes to collect mail (RFC 9051): sign in, list, fetch, delete. PHP no longer comes with an IMAP
 * extension, and hosts rarely add it.
 */
final class ImapClient
{
    /** @var resource */
    private $socket;

    private int $n = 0;

    private const LINE = 65536;

    public function __construct(string $host, int $port, string $user, #[\SensitiveParameter] string $password, private readonly int $timeout = 15)
    {
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        $context = stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true]]);
        $name = str_contains($host, ':') ? "[{$host}]" : $host;
        $socket = @stream_socket_client(($port === 993 ? 'ssl://' : 'tcp://').$name.':'.$port, $code, $why, $timeout, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new CannotCollect('We couldn’t reach '.$host.' on port '.$port.($why !== '' ? ': '.$why : '. Check the server name and the port.'));
        }
        $this->socket = $socket;
        stream_set_timeout($socket, $timeout);
        $hello = $this->line();
        if (! str_starts_with($hello, '* OK') && ! str_starts_with($hello, '* PREAUTH')) {
            throw new CannotCollect($host.' answered, but not like a mailbox server. Is the port right? It’s usually 993.');
        }
        if ($port !== 993) {
            $secured = $this->ask('STARTTLS', false) !== null && @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) === true;
            if (! $secured && ! $local) {
                throw new CannotCollect($host.' doesn’t offer a secure connection on port '.$port.', so we didn’t send the password. Try port 993.');
            }
        }
        if ($this->ask('LOGIN '.self::quote($user).' '.self::quote($password), false) === null) {
            throw new CannotCollect('The mailbox said no to this username and password. Some providers want an app password.');
        }
    }

    /** @return array{validity: int, next: int} */
    public function open(): array
    {
        $said = implode("\n", $this->ask('SELECT INBOX') ?? []);

        return ['validity' => preg_match('/\[UIDVALIDITY (\d+)/i', $said, $m) ? (int) $m[1] : 0, 'next' => preg_match('/\[UIDNEXT (\d+)/i', $said, $m) ? (int) $m[1] : 1];
    }

    /** @return list<int> */
    public function since(int $uid, ?int $days = null): array
    {
        $out = [];
        foreach ($this->ask('UID SEARCH UID '.max(1, $uid).':*'.($days === null ? '' : ' SINCE '.now()->subDays($days)->format('j-M-Y'))) ?? [] as $line) {
            if (preg_match('/^\* SEARCH([\d ]*)/i', $line, $m)) {
                $out = array_merge($out, array_map(intval(...), preg_split('/ /', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY) ?: []));
            }
        }
        // "9:*" always names the newest one, even when that is older than 9.
        $out = array_values(array_filter($out, fn (int $id) => $id >= $uid));
        sort($out);

        return $out;
    }

    public function size(int $uid): ?int
    {
        return preg_match('/RFC822\.SIZE (\d+)/i', implode("\n", $this->ask("UID FETCH {$uid} (RFC822.SIZE)") ?? []), $m) ? (int) $m[1] : null;
    }

    /** The email as it is, without marking it read. */
    public function raw(int $uid): ?string
    {
        $literals = [];
        $this->ask("UID FETCH {$uid} (BODY.PEEK[])", true, $literals);

        return $literals[0] ?? null;
    }

    public function delete(int $uid): void
    {
        $this->ask("UID STORE {$uid} +FLAGS.SILENT (\\Deleted)");
        // Only this one, where the server can (UIDPLUS): a plain EXPUNGE would also remove what the owner marked.
        $this->ask("UID EXPUNGE {$uid}", false);
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            @fwrite($this->socket, 'Z LOGOUT'."\r\n");
            fclose($this->socket);
        }
    }

    /**
     * @param  list<string>  $literals  what came as a block of bytes
     * @return list<string>|null the lines before the answer, null when it said no and that's allowed
     */
    private function ask(string $command, bool $must = true, array &$literals = []): ?array
    {
        $tag = 'F'.(++$this->n);
        if (@fwrite($this->socket, $tag.' '.$command."\r\n") === false) {
            throw new CannotCollect('The mailbox server hung up.');
        }
        $lines = [];
        while (true) {
            $line = $this->line();
            while (preg_match('/\{(\d+)\}$/', $line, $m)) {
                $literals[] = $this->bytes((int) $m[1]);
                $line = $this->line();
            }
            if (str_starts_with($line, $tag.' ')) {
                if (preg_match('/^\S+ OK/i', $line)) {
                    return [...$lines, $line];
                }
                if ($must) {
                    throw new CannotCollect('The mailbox server said: '.mb_scrub(mb_strcut(substr($line, strlen($tag) + 1), 0, 200)));
                }

                return null;
            }
            $lines[] = $line;
        }
    }

    private function line(): string
    {
        $line = fgets($this->socket, self::LINE);
        if ($line === false) {
            throw new CannotCollect(stream_get_meta_data($this->socket)['timed_out'] ? 'The mailbox server didn’t answer within '.$this->timeout.' seconds.' : 'The mailbox server hung up.');
        }

        return rtrim($line, "\r\n");
    }

    private function bytes(int $n): string
    {
        $out = '';
        while (($left = $n - strlen($out)) > 0) {
            $piece = fread($this->socket, min($left, self::LINE));
            if ($piece === false || $piece === '') {
                throw new CannotCollect('The mailbox server hung up in the middle of an email.');
            }
            $out .= $piece;
        }

        return $out;
    }

    /** A line break in a password would start a command of its own. */
    private static function quote(#[\SensitiveParameter] string $s): string
    {
        if (preg_match('/[\r\n\0]/', $s)) {
            throw new CannotCollect('A username or password can’t have a line break in it.');
        }

        return '"'.addcslashes($s, '"\\').'"';
    }
}
