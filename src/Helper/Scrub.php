<?php

namespace Forumwright\Helper;

use Forumwright\Content\RichText;
use Forumwright\Members\Handle;
use Forumwright\Models\User;

/**
 * What is taken out of a member's words before they're sent: email addresses, @mentions of members, the names of the people
 * in the discussion when they have two words or more, and keys and passwords where we can tell. A one-word name typed
 * without the @ stays: "Mark" and "Will" are ordinary words too. The privacy page says exactly this.
 */
final class Scrub
{
    /** @var array<string, string> what someone is called here, small => what we say */
    private array $names = [];

    /** @var array<string, string> handle => what we say */
    private array $handles = [];

    /** Members looked up by the names typed with an @. In a post with more of them, every such name goes. */
    private const MENTIONS = 1000;

    private bool $many = false;

    /**
     * @param  iterable<array{0: User, 1: string}>  $people  the people in the discussion, and what each is called to the model
     * @param  string  $all  every text that will go through, to look up the members mentioned in one query
     */
    public function __construct(iterable $people, string $all)
    {
        foreach ($people as [$user, $called]) {
            $this->handles[$user->handle] = $called;
            if ($user->anonymized_at === null && preg_match('/\S\s+\S/u', trim($user->display_name)) === 1) {
                $this->names[trim($user->display_name)] = $called;
            }
        }
        uksort($this->names, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        preg_match_all('/@([A-Za-z0-9_]{1,30})/', $all, $m);
        $asked = array_values(array_unique(array_map(Handle::normalize(...), $m[1])));
        $this->many = count($asked) > self::MENTIONS;
        foreach (array_chunk(array_slice(array_diff($asked, array_keys($this->handles)), 0, self::MENTIONS), 500) as $some) {
            $this->handles += User::query()->whereIn('handle', $some)->pluck('handle')->mapWithKeys(fn (string $h) => [$h => 'a member'])->all();
        }
    }

    public function text(string $text): string
    {
        $text = (string) preg_replace('/(?<![\p{L}\p{N}._%+\-])[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}\-]+(?:\.[\p{L}\p{N}\-]+)+/u', '[email address]', $text);
        $text = (string) preg_replace(self::SECRETS, ['[key]', '[key]', '[key]', '$1[password]', '$1[password]', '$1[password]@'], $text);
        $text = (string) preg_replace_callback('/@([A-Za-z0-9_]{1,30})/', fn (array $m): string => isset($this->handles[$h = Handle::normalize($m[1])]) ? $this->handles[$h] : ($this->many ? 'a member' : $m[0]), $text);
        foreach ($this->names as $name => $called) {
            $pattern = implode('\s+', array_map(fn (string $w) => preg_quote($w, '/'), preg_split('/\s+/u', $name) ?: []));
            $text = (string) preg_replace('/(?<![\p{L}\p{N}])'.$pattern.'(?![\p{L}\p{N}])/iu', $called, $text);
        }

        return $text;
    }

    private const SECRET = '(?:password|passwd|pwd|passphrase|secret|api[ _-]?key|token)';

    private const SECRETS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(?:-----END [A-Z ]*PRIVATE KEY-----|\z)/s',
        '/\b(?:sk|pk|rk|ghp|gho|ghs|glpat|xox[abpr]|AKIA|AIza|whsec|key)[-_]?[A-Za-z0-9_\-]{16,}/',
        '/(?<![A-Za-z0-9+\/_\-])(?=[A-Za-z0-9+\/_\-]*\d)(?=[A-Za-z0-9+\/_\-]*[A-Za-z])[A-Za-z0-9+_\-]{32,}={0,2}/',
        '/\b('.self::SECRET.'\s*(?:is\s*)?[:=]\s*)["\']?[^\s"\']{4,}["\']?/iu',
        // "My password is wrong" says something, "my password is wr0ng" is one: a digit or a sign in it, or marks around it.
        '/\b('.self::SECRET.'\s+is\s+(?:(?:now|still|just)\s+)?)(?:["\'“‘][^\s"\'”’]{4,}["\'”’]?|(?=[^\s"\']*?(?:\d|[^\p{L}\p{N}\s.,;:!?…()\-’]|[.,;:!?][\p{L}\p{N}]))[^\s"\']{4,})/iu',
        '~(://[^\s:/@]+:)[^\s@/]+@~',
    ];

    /**
     * The words of a post, a line per paragraph, quotes marked: what's left of the markup is what a reader would see. What
     * stands around a quote inside a quote is quoted as well.
     */
    public static function lines(string $html): string
    {
        $out = [];
        $deep = 0;
        foreach (preg_split('~(</?blockquote\b[^>]*>)~i', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $n => $part) {
            if ($n % 2 === 1) {
                $deep = str_starts_with($part, '</') ? max(0, $deep - 1) : $deep + 1;

                continue;
            }
            $part = (string) preg_replace(['~<img\b[^>]*>~i', '~<br\s*/?>|</(?:p|h[1-6]|li|pre|tr)>~i', '~<li\b[^>]*>~i'], ["\n[picture]\n", "\n", '- '], $part);
            foreach (explode("\n", $part) as $line) {
                $text = RichText::plain($line);
                if ($text !== '') {
                    $out[] = str_repeat('> ', $deep).$text;
                }
            }
        }

        return implode("\n", $out);
    }

    /**
     * Without the lines that repeat something that must stay out.
     *
     * @param  array<int, string>  $texts
     * @param  list<string>  $out
     * @param  bool  $all  $out has everything a quote here could come from. If not, a quote stays only when it's one of $texts.
     * @return array<int, string>
     */
    public static function without(array $texts, array $out, bool $all): array
    {
        $lines = $quotes = [];
        foreach ($texts as $id => $text) {
            foreach (explode("\n", $text) as $line) {
                $quote = str_starts_with($line, '> ');
                $lines[] = [$line, $quote ? 4 : 6, $quote];
                $quotes[] = $quote;
            }
        }
        $repeats = Shared::parts($lines, $out);
        $known = $all || ! in_array(true, $quotes, true) ? [] : Shared::parts($lines, array_map(fn (string $t): string => (string) preg_replace('/^> .*$/m', '', $t), $texts));
        $n = 0;
        foreach ($texts as $id => $text) {
            $kept = [];
            foreach (explode("\n", $text) as $line) {
                $kept[] = $repeats[$n] > 0 || ($known !== [] && $quotes[$n] && $known[$n] < 1) ? '[a quote that was left out]' : $line;
                $n++;
            }
            $texts[$id] = implode("\n", $kept);
        }

        return $texts;
    }
}
