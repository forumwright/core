<?php

namespace Forumwright\Knowledge;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Access\PlaceLevels;
use Forumwright\Access\StaffOnly;
use Forumwright\Models\KbArticle;
use Forumwright\Models\KbSection;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** What managers do with sections and the order of what's in them. */
final class Sections
{
    /** The pictures a section can choose from. */
    public const ICONS = ['book', 'server', 'flag', 'mail', 'card', 'net', 'back', 'box', 'people', 'chat', 'globe', 'code', 'spark', 'lock'];

    /** Dark enough for white on every one of them. */
    public const COLORS = ['#2b59c3', '#0e7490', '#b45309', '#15703c', '#6d3fc0', '#475569', '#be3a6b', '#a8324a'];

    /** Words that lift a section that comes last in search: so many, and so long. */
    public const WORDS = 40;

    public const WORD = 60;

    /** Setting: who has something to read here (one of PlaceLevels::LEVELS, or '' for nobody yet). */
    public const READERS = 'kb.readers';

    public function __construct(
        private readonly Connection $db,
        private readonly Articles $articles,
        private readonly PlaceLevels $levels,
        private readonly AccessResolver $access,
        private readonly AuditLog $log,
        private readonly Settings $settings,
    ) {}

    /**
     * What isn't in $data about search stays as it was.
     *
     * @param  array{name: string, description?: string|null, icon?: string, color?: string, parent_id?: int|null, level?: string, comes_last?: bool, lift_words?: list<string>, counts_in?: list<int>}  $data
     */
    public function save(User $by, ?KbSection $section, array $data): KbSection
    {
        $this->mayManage($by);
        $name = trim(mb_substr($data['name'], 0, 80));
        $parent = ($data['parent_id'] ?? null) === null ? null : $this->articles->sections()->get((int) $data['parent_id']);
        $words = isset($data['lift_words']) ? self::words($data['lift_words']) : null;
        $errors = array_filter([
            'name' => $name === '' ? 'Give the section a name.' : null,
            'parent_id' => $parent !== null && ($parent->parent_id !== null || $parent->id === $section?->id || ($section !== null && $this->articles->sections()->contains('parent_id', $section->id)))
                ? 'Sections go one level deep: pick a section that isn’t inside another, and has none of this one’s own.' : null,
            'lift_words' => $words === null ? null : self::wrong($words),
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $new = $section === null;
        $section ??= new KbSection(['slug' => $this->address($name), 'position' => min(65535, (int) KbSection::query()->max('position') + 1)]);
        $this->db->transaction(function () use ($section, $name, $data, $parent, $words) {
            $section->fill([
                'name' => $name, 'description' => trim(mb_substr((string) ($data['description'] ?? ''), 0, 200)) ?: null, 'parent_id' => $parent?->id,
                'icon' => in_array($data['icon'] ?? '', self::ICONS, true) ? $data['icon'] : 'book',
                'color' => in_array($data['color'] ?? '', self::COLORS, true) ? $data['color'] : self::COLORS[0],
                'comes_last' => (bool) ($data['comes_last'] ?? $section->comes_last), 'lift_words' => $words ?? $section->lift_words,
                'counts_in' => isset($data['counts_in']) ? Tag::query()->whereIn('id', $data['counts_in'])->orderBy('id')->pluck('id')->all() : $section->counts_in,
            ])->save();
            $this->levels->write('forum.view', $section, $data['level'] ?? PlaceLevels::EVERYONE);
        });
        $this->articles->flush();
        $this->count();
        $this->log->record($by, $new ? 'kb.section_add' : 'kb.section_edit', 'kb_section', $section->id, ['name' => $name, 'read' => $data['level'] ?? PlaceLevels::EVERYONE]);

        return $section;
    }

    /** Only an empty one: articles, and sections inside it that would suddenly be open to more people, go somewhere first. */
    public function delete(User $by, KbSection $section): void
    {
        $this->mayManage($by);
        if (KbArticle::query()->where('section_id', $section->id)->exists() || KbSection::query()->where('parent_id', $section->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'Move or delete what’s in this section first.']);
        }
        $this->db->transaction(function () use ($section) {
            $this->db->table('role_permissions')->where(['scope' => 'kb_section', 'scope_id' => $section->id])->delete();
            $section->delete();
        });
        $this->access->changed();
        $this->articles->flush();
        $this->log->record($by, 'kb.section_delete', 'kb_section', $section->id, ['name' => $section->name]);
    }

    /** A section dragged to a place in the list. */
    public function place(User $by, int $id, int $position): void
    {
        $this->mayManage($by);
        $this->order('kb_sections', $this->articles->sections()->keys(), $id, $position);
        $this->articles->flush();
    }

    /** An article moved to a place in its section. */
    public function placeArticle(User $by, KbArticle $article, int $position): void
    {
        $this->mayManage($by);
        $this->order('kb_articles', KbArticle::query()->where('section_id', $article->section_id)->orderBy('position')->orderBy('id')->pluck('id'), $article->id, $position);
    }

    /**
     * Who can read each section, the one it's in counted too.
     *
     * @return array<int, string> section id => everyone, members, staff or admins
     */
    public function readers(): array
    {
        $own = $this->own();
        $rank = array_flip(PlaceLevels::LEVELS);

        return $this->articles->sections()->map(function (KbSection $s) use ($own, $rank): string {
            $above = $s->parent_id === null ? PlaceLevels::EVERYONE : $own[$s->parent_id] ?? PlaceLevels::EVERYONE;

            return $rank[$above] > $rank[$own[$s->id]] ? $above : $own[$s->id];
        })->all();
    }

    /** @return array<int, string> what each section says itself */
    public function own(): array
    {
        $levels = $this->levels->read('kb_section', ['forum.view']);

        return $this->articles->sections()->map(fn (KbSection $s): string => $levels[$s->id.'|forum.view'] ?? PlaceLevels::EVERYONE)->all();
    }

    /** Whether there are articles at all, and who has one to read: saved, so no other page has to ask the database. */
    public function count(): void
    {
        $with = KbArticle::query()->whereNotNull('published_at')->whereNull('withheld_at')->distinct()->pluck('section_id');
        $levels = array_intersect_key($this->readers(), $with->flip()->all());
        $widest = collect(PlaceLevels::LEVELS)->first(fn (string $l) => in_array($l, $levels, true), '');
        foreach (['kb.any' => KbArticle::query()->exists(), self::READERS => $widest] as $key => $is) {
            if ($this->settings->get($key) !== $is) {
                $this->settings->set($key, $is);
            }
        }
    }

    /** Whether this person has something to read here, without a query. */
    public function shown(?User $viewer): bool
    {
        return match ($this->settings->get(self::READERS, '')) {
            PlaceLevels::EVERYONE => true,
            PlaceLevels::MEMBERS => $viewer !== null && ($viewer->hasArrived() || $this->access->can($viewer, 'settings.manage')),
            PlaceLevels::STAFF, PlaceLevels::ADMINS => $viewer !== null && $this->access->can($viewer, StaffOnly::LEVELS[$this->settings->get(self::READERS)]),
            default => false,
        };
    }

    /** @param Collection<int, int> $ids in the order they're in now */
    private function order(string $table, Collection $ids, int $id, int $position): void
    {
        if (! $ids->contains($id)) {
            return;
        }
        $order = $ids->reject(fn (int $i) => $i === $id)->values()->all();
        array_splice($order, max(0, min($position, count($order))), 0, [$id]);
        $this->db->transaction(function () use ($table, $order) {
            foreach ($order as $at => $one) {
                $this->db->table($table)->where('id', $one)->where('position', '!=', $at)->update(['position' => $at]);
            }
        });
    }

    /**
     * @param  list<string>  $words
     * @return list<string> each once, however it was typed
     */
    private static function words(array $words): array
    {
        $out = [];
        foreach ($words as $word) {
            $word = trim((string) preg_replace('/\s+/u', ' ', $word));
            $out['-'.mb_strtolower($word)] ??= $word; // "-": PHP makes a number of the key "2027"
        }
        unset($out['-']);

        return array_values($out);
    }

    /** @param list<string> $words */
    private static function wrong(array $words): ?string
    {
        $short = collect($words)->first(fn (string $w): bool => mb_strlen($w) < 2);
        $long = collect($words)->first(fn (string $w): bool => mb_strlen($w) > self::WORD);

        return match (true) {
            count($words) > self::WORDS => 'That’s '.count($words).' words. '.self::WORDS.' is the most.',
            $short !== null => '“'.$short.'” would be in nearly every question. Use at least 2 letters.',
            $long !== null => '“'.mb_substr($long, 0, 30).'…” is too long. '.self::WORD.' letters is the most.',
            default => null,
        };
    }

    private function address(string $name): string
    {
        $base = Str::limit(Str::slug($name), 70, '') ?: 'section';
        $slug = $base;
        // Only digits would read as an article's number.
        for ($n = 2; in_array($slug, KbSection::RESERVED, true) || ctype_digit($slug[0]) || KbSection::query()->where('slug', $slug)->exists(); $n++) {
            $slug = ctype_digit($base[0]) ? 's-'.$base.($n > 2 ? '-'.$n : '') : $base.'-'.$n;
        }

        return $slug;
    }

    private function mayManage(User $by): void
    {
        if (! $this->articles->canManage($by)) {
            throw new AuthorizationException;
        }
    }
}
