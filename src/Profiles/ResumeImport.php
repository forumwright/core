<?php

namespace Forumwright\Profiles;

use Forumwright\Models\DossierEntry;
use Forumwright\Models\DossierSkill;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds what a member picked from their resume to their professional profile, all of it or nothing. Their browser read the
 * file, so everything here is something a stranger typed: each line goes through the editor's own checks again.
 */
final class ResumeImport
{
    public function __construct(private readonly Dossiers $dossiers) {}

    /**
     * Who may see each part is saved first, in the same step: there's no moment in which something hidden can be seen.
     * What's there already stays as it is, so pressing twice adds nothing twice.
     *
     * @param  array<array-key, mixed>  $entries  each: kind, and what EntryRules asks for
     * @param  array<array-key, mixed>  $skills  names
     * @param  array<array-key, mixed>  $visibility  section => everyone | members | connections | me
     * @return array{added: int, there: int, left: list<string>} left: skills this community's list doesn't have
     *
     * @throws ValidationException with "entries.3.title" and the like as keys
     */
    public function add(User $owner, array $entries, array $skills, array $visibility = []): array
    {
        abort_unless($this->dossiers->canReadResumes($owner), 403);
        [$rows, $names, $visibility] = [$this->entries($entries), $this->skills($skills), $this->visibility($visibility)];

        return DB::transaction(function () use ($owner, $rows, $names, $visibility): array {
            // Two presses at once wait for each other here.
            $user = User::query()->whereKey($owner->id)->lockForUpdate()->first();
            abort_if($user === null || $user->anonymized_at !== null, 404);
            if ($visibility !== []) {
                $dossier = $this->dossiers->find($user);
                $dossier->visibility = [...$this->dossiers->visibility($dossier), ...$visibility];
                $dossier->save();
            }
            [$added, $there] = $this->saveEntries($user, $rows);
            [$more, $known, $left] = $this->saveSkills($user, $names);

            return ['added' => $added + $more, 'there' => $there + $known, 'left' => $left];
        }, 3);
    }

    /**
     * @param  array<array-key, mixed>  $entries
     * @return array<string, array<string, mixed>> "entries.3" => columns
     */
    private function entries(array $entries): array
    {
        $most = EntryRules::MAX_ENTRIES * count(DossierEntry::KINDS);
        if (count($entries) > $most) {
            throw ValidationException::withMessages(['entries' => __('forumwright::dossier.too_many', ['max' => EntryRules::MAX_ENTRIES])]);
        }
        $rows = $wrong = [];
        foreach (array_values($entries) as $i => $entry) {
            try {
                $entry = is_array($entry) ? $entry : [];
                $rows["entries.{$i}"] = EntryRules::check(is_string($entry['kind'] ?? null) ? $entry['kind'] : '', $entry + ['visibility' => 'everyone']);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $wrong["entries.{$i}.{$field}"] = $messages;
                }
            }
        }
        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }

        return $rows;
    }

    /**
     * @param  array<array-key, mixed>  $skills
     * @return array<string, string> each once: how it's compared => how it's written
     */
    private function skills(array $skills): array
    {
        $names = [];
        foreach (array_values($skills) as $i => $name) {
            $name = is_string($name) ? Str::squish(EntryRules::seen($name)) : '';
            if ($name === '' || mb_strlen($name) > 60) {
                throw ValidationException::withMessages(["skills.{$i}" => __('forumwright::dossier.bad_skill')]);
            }
            $names += [self::same($name) => $name];
        }
        if (count($names) > EntryRules::MAX_SKILLS) { // more than fit anywhere: not worth asking the database
            throw ValidationException::withMessages(['skills' => EntryRules::full('skills', 0)]);
        }

        return $names;
    }

    /**
     * @param  array<array-key, mixed>  $visibility
     * @return array<string, string>
     */
    private function visibility(array $visibility): array
    {
        foreach ($visibility as $section => $who) {
            if (! in_array($section, Dossiers::SECTIONS, true) || ! in_array($who, Dossiers::VISIBILITY, true)) {
                throw ValidationException::withMessages(['visibility' => __('forumwright::dossier.bad_visibility')]);
            }
        }

        return $visibility;
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @return array{int, int} added, already there
     */
    private function saveEntries(User $user, array $rows): array
    {
        $has = array_fill_keys(DossierEntry::KINDS, []);
        foreach (DossierEntry::query()->where('user_id', $user->id)->get() as $entry) {
            $has[$entry->kind][] = $entry;
        }
        $had = array_map(count(...), $has);
        $new = [];
        $there = 0;
        foreach ($rows as $at => $row) {
            $entry = new DossierEntry(['user_id' => $user->id] + $row);
            $kind = $has[$entry->kind];
            if (array_filter($kind, fn (DossierEntry $e) => self::isSame($e, $entry)) !== []) {
                $there++;

                continue;
            }
            if (count($kind) >= EntryRules::MAX_ENTRIES) {
                throw ValidationException::withMessages(["{$at}.title" => EntryRules::full($entry->kind, $had[$entry->kind])]);
            }
            $entry->position = max([0, ...array_map(fn (DossierEntry $e) => $e->position, $kind)]) + 1;
            $has[$entry->kind][] = $new[] = $entry;
        }
        foreach ($new as $entry) {
            $entry->save();
        }

        return [count($new), $there];
    }

    /**
     * @param  array<string, string>  $names
     * @return array{int, int, list<string>} added, already there, not in this community's list
     */
    private function saveSkills(User $user, array $names): array
    {
        $listed = [];
        foreach ($this->dossiers->catalogue() as $group) {
            foreach ($group['skills'] as $skill) {
                $listed += [self::same($skill) => [$skill, $group['category']]];
            }
        }
        $has = DossierSkill::query()->where('user_id', $user->id)->get(['name', 'position']);
        $known = $has->mapWithKeys(fn (DossierSkill $s) => [self::same($s->name) => true]);
        $position = (int) $has->max('position');
        $left = $rows = [];
        $there = 0;
        foreach ($names as $same => $name) {
            if (isset($known[$same])) {
                $there++; // its level and its group stay
            } elseif (! isset($listed[$same]) && ! $this->dossiers->customSkills()) {
                $left[] = $name;
            } else {
                [$name, $category] = $listed[$same] ?? [$name, null];
                $rows[] = ['user_id' => $user->id, 'name' => $name, 'category' => $category, 'level' => null, 'position' => ++$position, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        if ($has->count() + count($rows) > EntryRules::MAX_SKILLS) {
            throw ValidationException::withMessages(['skills' => EntryRules::full('skills', $has->count())]);
        }
        // To some databases "Café" and "Cafe" are one name: the first one stays.
        $added = $rows === [] ? 0 : DB::table('dossier_skills')->insertOrIgnore($rows);

        return [$added, $there + count($rows) - $added, $left];
    }

    /** "PHP" and "php " are the same. Databases don't agree on that, so it's decided here. */
    private static function same(?string $words): string
    {
        return mb_strtolower(Str::squish((string) $words));
    }

    /** The same job, school, language …: where only a year is known, or no date, the rest decides. */
    private static function isSame(DossierEntry $a, DossierEntry $b): bool
    {
        if ($a->kind === 'link') {
            return rtrim((string) $a->url, '/') === rtrim((string) $b->url, '/');
        }
        if (self::same($a->title) !== self::same($b->title) || self::same($a->org) !== self::same($b->org)) {
            return false;
        }

        return $a->kind === 'language' || $a->starts_on === null || $b->starts_on === null
            || $a->starts_on->format($a->starts_year_only || $b->starts_year_only ? 'Y' : 'Y-m') === $b->starts_on->format($a->starts_year_only || $b->starts_year_only ? 'Y' : 'Y-m');
    }
}
