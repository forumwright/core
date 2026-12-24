<?php

namespace Forumwright\Search;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Any of these words, best first: for a whole question instead of a few words typed in the search box. The fewer texts
 * have a word, the more it counts, and in a title it counts three times. The same order on every database.
 */
final class AnyWord
{
    /** Matches read for one word. A word that's in more than this says next to nothing. */
    private const MOST = 1000;

    private const MAX_TERMS = 12;

    /** Words people type in questions that say nothing about the answer. MariaDB leaves many of them out of its index. */
    public const SMALL = ['a', 'about', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'com', 'de', 'did', 'do', 'does', 'en', 'for', 'from', 'how', 'in', 'is', 'it', 'la', 'my', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'und', 'was', 'what', 'when', 'where', 'who', 'why', 'will', 'with', 'www'];

    /** More of them. The search page looks for these when they're typed there. */
    private const TALK = ['am', 'any', 'but', 'cant', 'could', 'doe', 'doesn', 'doesnt', 'don', 'dont', 'get', 'got', 'had', 'has', 'have', 'he', 'help', 'hello', 'hi', 'if', 'im', 'isn', 'isnt', 'ive', 'just', 'let', 'me', 'need', 'no', 'not', 'please', 'she', 'should', 'so', 'some', 'someone', 'something', 'still', 'thanks', 'their', 'them', 'then', 'there', 'they', 'those', 'too', 'use', 'want', 'we', 'were', 'which', 'would', 'yes', 'you', 'your'];

    /** @return list<string> the words worth looking for, as they were typed; two that are the same without their ending count once */
    public static function terms(string $q): array
    {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', mb_strtolower($q), $m);
        $out = [];
        foreach (array_diff($m[0], self::SMALL, self::TALK) as $word) {
            $out['-'.self::cut($word)] ??= $word; // "-": PHP makes a number of the key "2027"
        }

        return array_slice(array_values($out), 0, self::MAX_TERMS);
    }

    /**
     * A word without the ending that hides a match ("backups", "restoring", "stopped"), to look for as the start of a word.
     * Not for PostgreSQL, which cuts words in a way of its own: cut twice, "sett" or "identitie" finds nothing there.
     */
    public static function cut(string $word): string
    {
        if (preg_match('/^(\p{L}{3,}?)(ing|ed|(?<!s)s)$/u', $word, $m) !== 1) {
            return $word;
        }

        // "stopp" is "stop". "call" and "miss" are words, and "ad" would find "admin".
        return $m[2] === 's' ? $m[1] : (string) preg_replace('/^(\p{L}{2,})([bdfgmnprt])\2$/u', '$1$2', $m[1]);
    }

    /**
     * @param  list<string>  $terms  from terms()
     * @param  Closure(string|null): Builder  $rows  the ids of what has this word and may be read; null: of everything that may be
     * @param  Closure(list<int>): array<int, string>|null  $titles
     * @return array<int, float> id => how well it matches, best first
     */
    public static function rank(array $terms, Closure $rows, ?Closure $titles = null): array
    {
        if ($terms === []) {
            return [];
        }
        $cut = array_map(self::cut(...), $terms);
        $all = null;
        foreach (DB::getDriverName() === 'pgsql' ? $terms : $cut as $i => $term) {
            $one = $rows($term)->selectRaw($i.' as word')->limit(self::MOST);
            $all = $all === null ? $one : $all->unionAll($one);
        }
        $has = [];
        foreach ($all->get() as $row) {
            $has[(int) $row->word][] = (int) $row->id;
        }
        if ($has === []) {
            return [];
        }
        $total = DB::query()->fromSub($rows(null)->limit(self::MOST), 'some')->count();
        $worth = array_map(fn (array $ids): float => log(1 + max($total, count($ids)) / count($ids)), $has);
        $score = [];
        foreach ($has as $i => $ids) {
            foreach ($ids as $id) {
                $score[$id] = ($score[$id] ?? 0) + $worth[$i];
            }
        }
        foreach ($titles === null ? [] : $titles(array_keys($score)) as $id => $title) {
            foreach ($worth as $i => $w) {
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($cut[$i], '/').'/iu', $title) === 1) {
                    $score[$id] = ($score[$id] ?? 0) + 2 * $w;
                }
            }
        }
        uksort($score, fn (int $a, int $b): int => [$score[$b], $b] <=> [$score[$a], $a]);

        return $score;
    }
}
