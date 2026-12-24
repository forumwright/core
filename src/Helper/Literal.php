<?php

namespace Forumwright\Helper;

/**
 * Commands and web addresses in an answer. A made-up or cut command can wreck somebody's server, and an address can lead
 * them to a stranger, so both only go through when they are, word for word, in the source.
 */
final class Literal
{
    /** What follows one of these in a source still belongs to the command: "DELETE FROM x" isn't "DELETE FROM x WHERE …". */
    private const GOES_ON = '(?:--?[\p{L}\p{N}]|[|&<>\\\\\/$=~*{.]|[^\s]*[\/\\\\=$]|\[…\]|(?:WHERE|LIMIT|AND|OR|SET|VALUES)\b)';

    /** With any word after it. */
    private const CLEAR = 'sudo|doas|php artisan|chmod|chown|killall|pkill|systemctl|npx|rm|rmdir|wget|curl|crontab|mkfs\S*'
        .'|composer (?:require|update|install|remove|config|global|create-project|dump-autoload)|npm (?:i|ci|install|run|update|exec)|(?:pip3?|brew|apk|yum|dnf|apt|apt-get) (?:install|add|remove|purge|update|upgrade)'
        .'|git (?:clone|pull|push|reset|checkout|fetch|merge|rebase|stash|clean|config)|docker(?: |-)(?:run|exec|compose|stop|restart|rm|pull|system|volume)'
        .'|(?i:(?:drop|truncate|alter) (?:table|database))|DELETE FROM|INSERT INTO|UPDATE \S+ SET';

    /** Only with something after it that looks like an option, a path or a value: these are words as well. */
    private const MAYBE = 'php|composer|npm|yarn|pnpm|pip3?|python3?|node|ruby|perl|bash|sh|zsh|ssh|scp|rsync|mv|cp|ln|dd|kill|service|git|docker|podman|kubectl|mysql|mysqldump|mariadb|psql|pg_dump|redis-cli|tar|unzip|sed|awk|export|source|eval|nano|vim?|cat|echo|cd|touch|mkdir|iptables|ufw|certbot|nginx|powershell|cmd|openssl';

    private const VALUE = '(?:[-.\/~$*|&<>"\'\\\\]+[^\s]+|[^\s]*[\/\\\\=$*][^\s]*)';

    /** @return list<string> what someone could copy from this text and run: what stands in backticks, and commands without them */
    public static function commands(string $text): array
    {
        preg_match_all('/`([^`]+)`/u', $text, $marked);
        preg_match_all('/(?<![\p{L}\p{N}_\/.-])(?:(?:'.self::CLEAR.')\s+\S+|(?:'.self::MAYBE.')\s+'.self::VALUE.')(?:\s+'.self::VALUE.')*/u', self::one(str_replace(['`', '**'], '', $text)), $bare);

        return [...$marked[1], ...array_map(fn (string $c): string => rtrim($c, '.,:;!?)"\'”’'), $bare[0])];
    }

    /** @param list<string> $texts */
    public static function in(string $command, array $texts): bool
    {
        $command = self::one($command);
        $here = '/(?<![^\s"\'“”‘’`(\[{«])'.preg_quote($command, '/').'(?:[.,:;!?)\]}"\'“”‘’`»]+(?=\s|$)|(?=$|\s(?!'.self::GOES_ON.')))/u';

        return $command !== '' && array_filter($texts, fn (string $t): bool => preg_match($here, self::one($t)) === 1) !== [];
    }

    /** @return list<string> web addresses, also without https:// before them. A file name looks the same, and counts as one. */
    public static function addresses(string $text): array
    {
        preg_match_all('/(?<![\p{L}\p{N}_-])(?:(?:[\p{L}\p{N}_][\p{L}\p{N}_-]*\.)+(?:\p{L}{2,}|xn--[a-z0-9-]+)(?![\p{L}\p{N}_])|\d{1,3}(?:\.\d{1,3}){3}(?!\d))/iu', self::bare($text), $m);

        return array_values(array_unique($m[0]));
    }

    /** @param list<string> $texts */
    public static function names(string $address, array $texts): bool
    {
        $here = '/(?<![\p{L}\p{N}_-])(?<![\p{L}\p{N}]\.)'.preg_quote($address, '/').'(?![\p{L}\p{N}_-]|\.[\p{L}\p{N}])/iu';

        return array_filter($texts, fn (string $t): bool => preg_match($here, self::bare($t)) === 1) !== [];
    }

    private static function one(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** As a reader would see it: no marks, nothing invisible, and every kind of dot is a dot. */
    private static function bare(string $text): string
    {
        return (string) preg_replace('/\p{Cf}+/u', '', str_replace(['`', '*', '[.]', '(.)', '．', '。', '｡', '․'], ['', '', '.', '.', '.', '.', '.', '.'], $text));
    }
}
