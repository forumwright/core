<?php

namespace Forumwright\Profiles;

use Forumwright\Models\DossierEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a line of a professional profile may hold. The editor and a resume that's read in both ask here, whatever the
 * browser said, so the two can't drift apart.
 */
final class EntryRules
{
    public const MAX_ENTRIES = 30;

    public const MAX_SKILLS = 100;

    public const DESCRIPTION = 2000;

    /**
     * @param  array<string, mixed>  $form  title, org, location, starts and ends ("2013" or "2013-05"), current, description, url, cefr, visibility
     * @return array<string, mixed> the columns to save
     *
     * @throws ValidationException with the form's names as keys
     */
    public static function check(string $kind, array $form): array
    {
        if (! in_array($kind, DossierEntry::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => __('forumwright::dossier.unknown_kind')]);
        }
        // What nobody sees but which turns a line around or hides something in it: from a file, or pasted.
        $form = array_map(fn (mixed $v) => is_string($v) ? self::seen($v) : $v, $form);
        $date = ['nullable', 'string', 'regex:~^(19|20)\d\d(-(0[1-9]|1[0-2]))?$~D'];
        $url = ['nullable', 'string', 'max:500', 'regex:~^https?://[^\s]+$~iD'];
        $v = Validator::make($form, match ($kind) {
            'work', 'education' => ['title' => ['required', 'string', 'max:120'], 'org' => ['nullable', 'string', 'max:120'], 'location' => ['nullable', 'string', 'max:80'],
                'starts' => $date, 'ends' => $date, 'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION]],
            'certificate' => ['title' => ['required', 'string', 'max:120'], 'org' => ['nullable', 'string', 'max:120'], 'starts' => $date, 'url' => $url],
            'language' => ['title' => ['required', 'string', 'max:60'], 'cefr' => ['required', Rule::in(Dossiers::CEFR)]],
            default => ['url' => ['required', ...array_slice($url, 1)], 'title' => ['nullable', 'string', 'max:60'], 'visibility' => ['required', Rule::in(Dossiers::VISIBILITY)]],
        }, ['url.regex' => __('forumwright::dossier.bad_url'), 'url.required' => __('forumwright::dossier.bad_url'),
            'starts.regex' => __('forumwright::dossier.bad_date'), 'ends.regex' => __('forumwright::dossier.bad_date')]);
        $form = $v->validate();

        [$starts, $startsYear] = self::date($form['starts'] ?? null, 1);
        [$ends, $endsYear] = self::date($form['ends'] ?? null, 12);
        if ($starts !== null && $ends !== null && $ends->lt($starts)) {
            throw ValidationException::withMessages(['ends' => __('forumwright::dossier.end_before_start')]);
        }
        $text = fn (string $name) => trim((string) ($form[$name] ?? '')) ?: null;

        return ['kind' => $kind, 'title' => (string) $text('title'), 'org' => $text('org'), 'location' => $text('location'),
            'starts_on' => $starts, 'starts_year_only' => $startsYear, 'ends_on' => $ends, 'ends_year_only' => $endsYear,
            'description' => $text('description'), 'url' => $text('url'), 'cefr' => $text('cefr'), 'visibility' => $text('visibility')];
    }

    /** What's said when more don't fit: which kind, how many a profile holds, and how many there's still room for. */
    public static function full(string $kind, int $has): string
    {
        $max = $kind === 'skills' ? self::MAX_SKILLS : self::MAX_ENTRIES;

        return trans_choice('forumwright::dossier.full', max(0, $max - $has), ['max' => $max, 'has' => $has, 'things' => __('forumwright::dossier.things.'.$kind)]);
    }

    /** Without control characters, signs that change the direction of what follows, and other invisible ones. Lines stay. */
    public static function seen(string $text): string
    {
        return (string) preg_replace('/[^\P{Cc}\n\t]|[\x{00AD}\x{061C}\x{180E}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2069}\x{FEFF}\x{FFF9}-\x{FFFB}\x{E0000}-\x{E0FFF}]/u', '', mb_scrub($text));
    }

    /**
     * A year alone begins in January and ends in December, so that it sorts and draws as what it says.
     *
     * @return array{Carbon|null, bool}
     */
    private static function date(?string $said, int $month): array
    {
        if ($said === null || $said === '') {
            return [null, false];
        }
        $year = strlen($said) === 4;

        return [Carbon::createFromFormat('!Y-m-d', ($year ? $said.'-'.sprintf('%02d', $month) : $said).'-01'), $year];
    }
}
