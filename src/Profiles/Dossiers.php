<?php

namespace Forumwright\Profiles;

use Forumwright\Access\AccessResolver;
use Forumwright\Members\Connections;
use Forumwright\Members\Pictures;
use Forumwright\Models\Dossier;
use Forumwright\Models\DossierEntry;
use Forumwright\Models\DossierSkill;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Dossier: the professional side of a profile (headline, current role, a timeline of work and education drawn to
 * scale, skills with levels, languages, certificates, links and what the member is open to).
 *
 * Privacy: every section is seen by everyone, members, or only the member (and staff who look after members);
 * a link is never shown more widely than its section. What a viewer may not see is never read into the page.
 * Reading a dossier costs three queries, however many entries it holds.
 */
final class Dossiers
{
    public const SECTIONS = ['about', 'timeline', 'skills', 'languages', 'certificates', 'links', 'open_to'];

    public const VISIBILITY = ['everyone', 'members', 'connections', 'me'];

    public const CEFR = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'];

    public const OPEN_TO = ['collaboration', 'mentoring', 'freelance', 'jobs'];

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('dossier.enabled', true);
    }

    public function customSkills(): bool
    {
        return (bool) $this->settings->get('dossier.custom_skills', true);
    }

    /** @return array<string, string> key => label: what members can say they're open to */
    public function openToOptions(): array
    {
        $saved = $this->settings->get('dossier.open_to');
        if (is_array($saved) && $saved !== []) {
            $out = [];
            foreach ($saved as $label) {
                $label = trim((string) $label);
                if ($label !== '') {
                    $out[self::key($label)] = $label;
                }
            }

            return $out;
        }

        return collect(self::OPEN_TO)->mapWithKeys(fn ($k) => [$k => __("forumwright::dossier.open_{$k}")])->all();
    }

    /**
     * A long list of skills in two: the first ten, and the rest for whoever wants to see them all. A few more than ten stay
     * together: nobody needs a button for two.
     *
     * @param  array<string, Collection<int, DossierSkill>>  $groups
     * @return array{array<string, Collection<int, DossierSkill>>, array<string, Collection<int, DossierSkill>>}
     */
    public static function folded(array $groups, int $open = 10): array
    {
        if (array_sum(array_map(count(...), $groups)) <= $open + 3) {
            return [$groups, []];
        }
        $first = $rest = [];
        foreach ($groups as $name => $skills) {
            [$now, $later] = [$skills->take($open), $skills->slice(max(0, $open))];
            $open = max(0, $open - $now->count());
            $now->isEmpty() ?: $first[$name] = $now;
            $later->isEmpty() ?: $rest[$name] = $later;
        }

        return [$first, $rest];
    }

    /** @return list<array{category: string, skills: list<string>}> the admin's skill catalogue */
    public function catalogue(): array
    {
        $saved = $this->settings->get('dossier.catalogue');
        if (! is_array($saved)) {
            return [
                ['category' => 'Programming languages', 'skills' => ['PHP', 'JavaScript', 'TypeScript', 'Python', 'Go', 'Rust']],
                ['category' => 'Backend', 'skills' => ['Laravel', 'Node.js', 'PostgreSQL', 'MySQL', 'Redis', 'Docker']],
                ['category' => 'Frontend', 'skills' => ['HTML', 'CSS', 'React', 'Vue', 'Tailwind', 'Accessibility']],
            ];
        }
        $out = [];
        foreach ($saved as $row) {
            $cat = trim((string) ($row['category'] ?? ''));
            $skills = array_values(array_filter(array_map(fn ($s) => trim((string) $s), (array) ($row['skills'] ?? [])), fn ($s) => $s !== ''));
            if ($cat !== '' && $skills !== []) {
                $out[] = ['category' => $cat, 'skills' => $skills];
            }
        }

        return $out;
    }

    /** Who may change a dossier: its member (when they may edit their profile) or staff who look after members, for members below them as with everything else they do to one. */
    public function canEdit(?User $actor, User $owner): bool
    {
        if (! $actor instanceof User) {
            return false;
        }
        if ($actor->is($owner)) {
            return $actor->can('profile.edit') || $actor->can('moderate.members');
        }

        return $actor->can('moderate.members') && app(AccessResolver::class)->outranks($actor, $owner);
    }

    /** Reading in a resume and making one: only for one's own profile, and only for who may change it. */
    public function canUseResumes(?User $user): bool
    {
        return $this->enabled() && $user instanceof User && $user->can('profile.edit') && $user->can('resume.use');
    }

    /** Off: the site's owner turned reading resumes off. What was read in before stays. */
    public function canReadResumes(?User $user): bool
    {
        return $this->canUseResumes($user) && (bool) $this->settings->get('resume.read', true);
    }

    public function canMakeResumes(?User $user): bool
    {
        return $this->canUseResumes($user) && (bool) $this->settings->get('resume.make', true);
    }

    /** The paper a resume starts with, until its member picks one. */
    public function resumePaper(): string
    {
        $paper = $this->settings->get('resume.paper');

        return in_array($paper, ResumeChoices::PAPERS, true) ? $paper : ResumeChoices::PAPERS[0];
    }

    /** @param array<array-key, mixed> $said what the member chose for their resume */
    public function saveResume(User $owner, array $said): void
    {
        abort_unless($this->canMakeResumes($owner), 403);
        Dossier::query()->updateOrCreate(['user_id' => $owner->id], ['resume' => ResumeChoices::clean($said)]);
    }

    public function sees(string $visibility, User $owner, ?User $viewer): bool
    {
        return match ($visibility) {
            'everyone' => true,
            'members' => $viewer instanceof User && $viewer->hasVerifiedEmail(),
            'connections' => $viewer instanceof User && ($viewer->is($owner) || $viewer->can('moderate.members') || app(Connections::class)->connected($viewer, $owner)),
            default => $viewer instanceof User && ($viewer->is($owner) || $viewer->can('moderate.members')),
        };
    }

    /** The narrower of two visibilities (a link inside a section). */
    public static function narrower(string $a, string $b): string
    {
        return array_search($a, self::VISIBILITY, true) >= array_search($b, self::VISIBILITY, true) ? $a : $b;
    }

    public function find(User $owner): Dossier
    {
        return Dossier::query()->find($owner->id) ?? new Dossier(['user_id' => $owner->id]);
    }

    /** @return array<string, string> section => visibility, every section filled in (everyone by default) */
    public function visibility(Dossier $dossier): array
    {
        $saved = (array) ($dossier->visibility ?? []);
        $out = [];
        foreach (self::SECTIONS as $s) {
            $out[$s] = in_array($saved[$s] ?? null, self::VISIBILITY, true) ? $saved[$s] : 'everyone';
        }

        return $out;
    }

    /**
     * What this viewer may see of the member's dossier, ready for the page. Sections the viewer may not see, or
     * that hold nothing, are left out entirely.
     *
     * @return array{headline: ?string, role: ?string, open_to: list<string>, timeline: array<string, mixed>|null, skills: array<string, Collection<int, DossierSkill>>|null, languages: Collection<int, DossierEntry>|null, certificates: Collection<int, DossierEntry>|null, links: Collection<int, DossierEntry>|null, sees_certificates: bool, empty: bool}
     */
    public function forViewer(User $owner, ?User $viewer): array
    {
        $dossier = $this->find($owner);
        $vis = $this->visibility($dossier);
        $see = fn (string $s) => $this->sees($vis[$s], $owner, $viewer);

        $kinds = [];
        if ($see('timeline')) {
            array_push($kinds, 'work', 'education');
        }
        foreach (['certificates' => 'certificate', 'languages' => 'language', 'links' => 'link'] as $section => $kind) {
            if ($see($section)) {
                $kinds[] = $kind;
            }
        }
        $all = $kinds === [] ? new EloquentCollection : DossierEntry::query()->where('user_id', $owner->id)->whereIn('kind', $kinds)
            ->orderBy('position')->orderBy('id')->get();
        $of = fn (string $kind) => $all->where('kind', $kind)->values();
        $skills = $see('skills') ? DossierSkill::query()->where('user_id', $owner->id)->orderBy('position')->orderBy('id')->get() : collect();

        $links = $of('link')->filter(fn (DossierEntry $l) => $this->sees(self::narrower($vis['links'], $l->visibility ?? 'everyone'), $owner, $viewer))->values();
        $openLabels = $this->openToOptions();
        $openTo = $see('open_to') ? array_values(array_filter(array_map(fn ($k) => $openLabels[$k] ?? null, (array) ($dossier->open_to ?? [])))) : [];
        $timeline = $this->timeline($of('work')->concat($of('education')));
        $grouped = [];
        foreach ($skills as $s) {
            $grouped[$s->category ?: (string) __('forumwright::dossier.skills_other')][] = $s;
        }

        $out = [
            'headline' => $see('about') ? $dossier->headline : null,
            'role' => $see('about') ? $dossier->current_role : null,
            'open_to' => $openTo,
            'timeline' => $timeline,
            'skills' => $grouped === [] ? null : array_map(fn (array $list) => collect($list), $grouped),
            'languages' => $of('language')->isEmpty() ? null : $of('language'),
            'certificates' => $of('certificate')->isEmpty() ? null : $of('certificate'),
            'links' => $links->isEmpty() ? null : $links,
            'sees_certificates' => $see('certificates'),
        ];
        $out['empty'] = ! $out['headline'] && ! $out['role'] && $openTo === [] && $timeline === null && $out['skills'] === null
            && $out['languages'] === null && $out['certificates'] === null && $out['links'] === null;

        return $out;
    }

    /**
     * The timeline as a chart: each job or degree as a bar from its start to its end (or today), long empty stretches
     * folded, and the list itself, newest first. A bar's 'label' says where its name goes: in it, after or before it;
     * 'begins' and 'ends' take the name in. Positions are percentages.
     *
     * @param  Collection<int, DossierEntry>  $items
     * @return array{years: list<array{year: int, left: float}>, breaks: list<array{left: float, width: float, years: int}>, bars: list<array{entry: DossierEntry, lane: int, left: float, width: float, label: string, begins: float, ends: float}>, lanes: int, list: Collection<int, DossierEntry>}|null
     */
    public function timeline(Collection $items): ?array
    {
        $dated = $items->filter(fn (DossierEntry $e) => $e->starts_on !== null)->values();
        if ($items->isEmpty()) {
            return null;
        }
        $now = Carbon::now()->startOfMonth();
        $list = self::newestFirst($items);
        if ($dated->isEmpty()) {
            return ['years' => [], 'breaks' => [], 'bars' => [], 'lanes' => 0, 'list' => $list];
        }
        $end = fn (DossierEntry $e) => ($e->ends_on !== null && $e->ends_on->gte($e->starts_on)) ? $e->ends_on : ($e->ends_on === null ? $now->max($e->starts_on) : $e->starts_on);
        $scale = self::scale($dated->map(fn (DossierEntry $e) => [$e->starts_on->year, $end($e)->year + 1])->all());
        $month = fn (Carbon $d) => $d->year * 12 + $d->month - 1;

        $bars = $dated->map(function (DossierEntry $e) use ($scale, $month, $end) {
            $left = $scale['at']($month($e->starts_on));
            $width = max(self::BAR_MIN, $scale['at']($month($end($e)) + 1) - $left);
            $left = min($left, 100 - $width);
            // The name goes in the bar when it fits, else beside it: after, or before when there's no room after.
            $label = min(self::LABEL_MAX, (mb_strlen($e->org ?: $e->title) * 7 + 18) / self::CHART_PX * 100);
            $side = $label <= $width ? 'in' : ($left + $width + $label <= 100 ? 'after' : 'before');

            return ['entry' => $e, 'lane' => 0, 'left' => round($left, 2), 'width' => round($width, 2), 'label' => $side,
                'begins' => $side === 'before' ? $left - $label : $left, 'ends' => $side === 'after' ? $left + $width + $label : $left + $width];
        })->sortBy([['begins', 'asc'], ['ends', 'asc']])->values()->all();
        // Bars that would touch, names included, sit in lanes of their own.
        $lanes = [];
        foreach ($bars as $n => $bar) {
            $lane = 0;
            while (isset($lanes[$lane]) && $lanes[$lane] > $bar['begins'] + 0.01) {
                $lane++;
            }
            $lanes[$lane] = $bar['ends'];
            $bars[$n]['lane'] = $lane;
        }

        return ['years' => $scale['years'], 'breaks' => $scale['breaks'], 'bars' => $bars, 'lanes' => count($lanes), 'list' => $list];
    }

    /**
     * What they still do, then what ended last. What has no dates at all comes at the end.
     *
     * @param  Collection<int, DossierEntry>  $items
     * @return Collection<int, DossierEntry>
     */
    public static function newestFirst(Collection $items): Collection
    {
        return $items->sortByDesc(fn (DossierEntry $e) => $e->starts_on === null && $e->ends_on === null ? [0, 0, 0]
            : [$e->ends_on === null ? 2 : 1, $e->ends_on?->getTimestamp() ?? 0, $e->starts_on?->getTimestamp() ?? 0])->values();
    }

    /** The chart is drawn at least this wide (34rem): what fits is worked out for that. */
    private const CHART_PX = 544;

    /** The narrowest bar and the widest name beside one, in percent of the chart. */
    private const BAR_MIN = 2.5;

    private const LABEL_MAX = 34;

    /** Empty stretches of more than this many years are folded into a short break, the longest ones first. */
    private const FOLD_AFTER = 3;

    private const MAX_BREAKS = 3;

    private const MIN_YEARS = 4;

    private const BREAK_WIDTH = 11;

    /**
     * Years to positions, in percent. To scale, except that long stretches with nothing in them take a fixed, small
     * width: a career that starts decades after school would otherwise be a sliver at the edge.
     *
     * @param  list<array{0: int, 1: int}>  $spans  each entry's first year and the year after its last
     * @return array{at: \Closure(int): float, years: list<array{year: int, left: float}>, breaks: list<array{left: float, width: float, years: int}>}
     */
    private static function scale(array $spans): array
    {
        sort($spans);
        $parts = []; // stretches with something in them: [from, to)
        foreach ($spans as [$a, $b]) {
            $last = count($parts) - 1;
            if ($last >= 0 && $a <= $parts[$last][1]) {
                $parts[$last][1] = max($parts[$last][1], $b);
            } else {
                $parts[] = [$a, $b];
            }
        }
        $gaps = [];
        for ($i = 1; $i < count($parts); $i++) {
            $gaps[$i] = $parts[$i][0] - $parts[$i - 1][1];
        }
        arsort($gaps);
        $folded = array_slice(array_filter($gaps, fn (int $g) => $g > self::FOLD_AFTER), 0, self::MAX_BREAKS, true);
        $drawn = []; // what is drawn to scale: the parts, joined over every gap that isn't folded
        foreach ($parts as $i => $part) {
            if ($i === 0 || isset($folded[$i])) {
                $drawn[] = $part;
            } else {
                $drawn[count($drawn) - 1][1] = $part[1];
            }
        }
        // A chart of only a year or two starts a little earlier: a bar alone says nothing without years around it.
        $drawn[0][0] -= max(0, self::MIN_YEARS - array_sum(array_map(fn (array $p) => $p[1] - $p[0], $drawn)));
        $perYear = (100 - self::BREAK_WIDTH * count($folded)) / array_sum(array_map(fn (array $p) => $p[1] - $p[0], $drawn));

        $years = [];
        $breaks = [];
        $left = 0.0;
        foreach ($drawn as $i => [$from, $to]) {
            if ($i > 0) {
                $breaks[] = ['left' => round($left, 2), 'width' => (float) self::BREAK_WIDTH, 'years' => $from - $drawn[$i - 1][1]];
                $left += self::BREAK_WIDTH;
            }
            $drawn[$i][2] = $left;
            // A year every so often, so that the numbers never touch.
            $step = max(1, (int) ceil(8 / $perYear));
            for ($y = $from; $y < $to; $y += $step) {
                if ($y === $from || ($to - $y) * $perYear >= 6) {
                    $years[] = ['year' => $y, 'left' => round($left + ($y - $from) * $perYear, 2)];
                }
            }
            $left += ($to - $from) * $perYear;
        }
        $at = function (int $month) use ($drawn, $perYear): float {
            foreach ($drawn as [$from, $to, $left]) {
                if ($month <= $to * 12) {
                    return $left + max(0, $month / 12 - $from) * $perYear;
                }
            }

            return 100.0;
        };

        return ['at' => $at, 'years' => $years, 'breaks' => $breaks];
    }

    /** An entry's dates in words: "Mar 2022 – Present", "2013 – 2015", "Until 2013", or nothing when none are known. */
    public static function dates(DossierEntry $e): string
    {
        $say = fn (Carbon $date, bool $yearOnly) => $date->isoFormat($yearOnly ? 'YYYY' : 'MMM YYYY');
        $from = $e->starts_on === null ? null : $say($e->starts_on, $e->starts_year_only);
        $to = $e->ends_on === null ? null : $say($e->ends_on, $e->ends_year_only);

        return match (true) {
            $e->kind === 'certificate' => (string) $from,
            $from === null => $to === null ? '' : ($e->kind === 'education' ? $to : __('forumwright::dossier.until', ['date' => $to])),
            $from === $to => $from,
            default => $from.' – '.($to ?? __('forumwright::dossier.present')),
        };
    }

    /** How long an entry lasted, in years and months ("3 yrs 2 mos"). Not where only a year is known: that would be made up. */
    public static function duration(DossierEntry $e): string
    {
        if ($e->starts_on === null || $e->starts_year_only || $e->ends_year_only) {
            return '';
        }
        $months = max(1, (int) $e->starts_on->copy()->startOfMonth()->diffInMonths(($e->ends_on ?? Carbon::now())->copy()->startOfMonth()) + 1);
        $y = intdiv($months, 12);
        $m = $months % 12;

        return trim(($y ? trans_choice('forumwright::dossier.years', $y, ['count' => $y]) : '').' '.($m ? trans_choice('forumwright::dossier.months', $m, ['count' => $m]) : ''));
    }

    /**
     * A certificate picture, re-encoded (WebP, at most 1200 px wide) under a random name: the uploaded file is never
     * kept or served, so its metadata (a phone photo's location) is gone. Returns the stored path.
     */
    public function storeImage(User $owner, UploadedFile $file): string
    {
        $src = Pictures::read($file->getRealPath(), 'picture');
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, 1200 / max(1, $w));
        $dw = max(1, (int) round($w * $scale));
        $dh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($dw, $dh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $w, $h);
        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($dst, null, 82);
        if (! $webp) {
            imagepng($dst, null, 7);
        }
        $bytes = (string) ob_get_clean();
        $path = 'dossier/'.$owner->id.'-'.Str::lower(Str::random(16)).($webp ? '.webp' : '.png');
        Pictures::keep('public', $path, $bytes, 'picture');

        return $path;
    }

    public static function key(string $label): string
    {
        return substr(preg_replace('/[^a-z0-9]+/', '-', strtolower($label)) ?: 'item', 0, 40);
    }

    /** A link's kind from its address, for the icon. */
    public static function linkKind(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (['linkedin.com' => 'linkedin', 'github.com' => 'github', 'gitlab.com' => 'gitlab', 'x.com' => 'x', 'twitter.com' => 'x', 'instagram.com' => 'instagram', 'youtube.com' => 'youtube', 'dribbble.com' => 'dribbble', 'behance.net' => 'behance'] as $domain => $kind) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $kind;
            }
        }
        if (preg_match('~/@[A-Za-z0-9_]+$~', (string) parse_url($url, PHP_URL_PATH))) {
            return 'mastodon';
        }

        return 'web';
    }
}
