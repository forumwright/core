<?php

namespace Forumwright\Helper;

/** Whether two texts share a run of words: to find a quote of something that must stay out, or our own instructions in an answer. */
final class Shared
{
    /** @return list<string> the words, small and without marks */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $m);

        return $m[0];
    }

    /** @param int $run this many words in a row count as a quote */
    public static function has(string $text, string $other, int $run): bool
    {
        return self::parts([[$text, $run, false]], [$other])[0] > 0;
    }

    /**
     * How much of each line is in the texts, from 0 to 1: its runs of words that are. Every text is read once, however many
     * lines there are.
     *
     * @param  list<array{string, int, bool}>  $lines  the line, how many words make a run, and whether a shorter line counts too, as a whole
     * @param  iterable<string>  $texts
     * @return list<float>
     */
    public static function parts(array $lines, iterable $texts): array
    {
        $found = $runs = [];
        foreach ($lines as $i => [$line, $run, $whole]) {
            $words = self::words($line);
            $long = $whole ? min($run, count($words)) : $run;
            $runs[$i] = [$words, $long];
            foreach (self::runs($words, $long) as $one) {
                $found[$long][$one] = false;
            }
        }
        foreach ($texts as $text) {
            $words = self::words($text);
            foreach (array_keys($found) as $long) {
                foreach (self::runs($words, $long) as $one) {
                    if (isset($found[$long][$one])) {
                        $found[$long][$one] = true;
                    }
                }
            }
        }
        $out = [];
        foreach ($runs as [$words, $long]) {
            $all = $hit = 0;
            foreach (self::runs($words, $long) as $one) {
                $all++;
                $hit += (int) $found[$long][$one];
            }
            $out[] = $all === 0 ? 0.0 : $hit / $all;
        }

        return $out;
    }

    /**
     * @param  list<string>  $words
     * @return iterable<string> " one two three", " two three four" …
     */
    private static function runs(array $words, int $long): iterable
    {
        for ($i = 0, $last = $long < 1 ? -1 : count($words) - $long; $i <= $last; $i++) {
            $run = '';
            for ($n = $i; $n < $i + $long; $n++) {
                $run .= ' '.$words[$n];
            }
            yield $run;
        }
    }
}
