<?php

namespace Forumwright\Extensions;

use Composer\Semver\Constraint\Constraint;
use Composer\Semver\Interval;
use Composer\Semver\Intervals;
use Composer\Semver\VersionParser;
use UnexpectedValueException;

/**
 * What an extension asks for, for people who have never seen a "^": "^0.1.1" is "Forumwright 0.1.1 or newer".
 */
final class Needs
{
    /**
     * Where the words would be wrong they say more: for a site on 0.3, "^0.1.1" is "0.1.1 or newer, but older than 0.2".
     *
     * @param  string  $what  Forumwright, PHP or a package
     * @param  string|null  $have  the version that's here, when we know it
     */
    public static function words(string $what, string $constraint, ?string $have = null): string
    {
        try {
            $all = Intervals::get((new VersionParser)->parseConstraints($constraint))['numeric'];
            $have = $have === null ? null : (new VersionParser)->normalize($have);
        } catch (UnexpectedValueException) {
            $all = [];
        }
        // Several stretches ("^0.9 || ^2.0"): the one we're in or the next one up, and the last one when we're past them all.
        $open = $have === null ? $all : array_values(array_filter($all, fn (Interval $i): bool => version_compare($have, $i->getEnd()->getVersion(), $i->getEnd()->getOperator())));
        $one = $open[0] ?? ($all === [] ? null : $all[array_key_last($all)]);
        if ($one === null || ($have === null && count($all) > 1)) {
            return 'a certain version of '.$what;
        }
        [$from, $to] = [$one->getStart(), $one->getEnd()];
        $low = (string) $from === (string) Interval::fromZero() ? null : self::version($from, $constraint);
        $high = (string) $to === (string) Interval::untilPositiveInfinity() ? null : self::version($to, $constraint);
        if ($low !== null && $from->getVersion() === $to->getVersion()) {
            return "{$what} {$low} exactly";
        }
        $below = $high === null ? '' : ($to->getOperator() === '<=' ? $high.' or older' : 'older than '.$high);
        if ($low === null) {
            return $what.' '.($below ?: 'in any version');
        }
        // The end of "^" and "~" only matters to whoever is past it. One that its maker wrote down is always said.
        $said = $below !== '' && ($have === null || $open === [] || preg_match('/<| - /', $constraint) === 1);

        return $what.' '.($from->getOperator() === '>' ? 'newer than '.$low : $low.' or newer').($said ? ', but '.$below : '');
    }

    /** As its maker wrote it; an end that only follows from it ("^0.1.1" ends before 0.2.0.0-dev) in as few numbers as it takes. */
    private static function version(Constraint $at, string $constraint): string
    {
        $version = (string) preg_replace('/-dev$/', '', $at->getVersion());
        preg_match_all('/\d+(?:\.\d+)*(?:-?(?:alpha|beta|rc|patch|pl|a|b|p)[.\d]*)?/i', $constraint, $written);
        foreach ($written[0] as $one) {
            if ((new VersionParser)->normalize($one) === $version) {
                return $one;
            }
        }

        return (string) preg_replace('/^(\d+\.\d+(?:\.[1-9]\d*)?)(?:\.0)+(?=-|$)/', '$1', $version);
    }
}
