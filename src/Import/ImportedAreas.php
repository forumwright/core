<?php

namespace Forumwright\Import;

use Forumwright\Access\AuditLog;
use Forumwright\Federation\RecallPosts;
use Forumwright\Forum\TagPermissions;
use Forumwright\Helper\Setup;
use Forumwright\Mail\Inbound\MailIn;
use Forumwright\Models\Post;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The areas an import brought over (tags, forums, categories, spaces), and whether guests could read them on the old
 * community. What was decided is kept in import_map beside the area itself, as one of the kinds below. An area without one
 * came over before Forumwright looked at that (0.1.0-alpha.124 and older): the owner is asked to check it.
 */
final class ImportedAreas
{
    /** Guests could read it there. */
    public const OPEN = 'area_open';

    /** They couldn't, or it couldn't be told: only admins can see it here, unless the owner lets others in. */
    public const CLOSED = 'area_closed';

    /** The owner looked at it here, and it stays as it is. */
    public const CHECKED = 'area_checked';

    /** The setting with the tag a new site starts with. */
    public const FIRST_TAG = 'install.first_tag';

    private const DECISIONS = [self::OPEN, self::CLOSED, self::CHECKED];

    /** Where discussions go that had no area, or none that's known: 'fallback' in import_map, one for each. */
    private const FALLBACK = [self::OPEN => 1, self::CLOSED => 2];

    public function __construct(private readonly string $source, private readonly TagPermissions $permissions) {}

    /** What was decided for an area that came over, or null. */
    public function decision(int $old): ?string
    {
        return DB::table('import_map')->where('source', $this->source)->whereIn('kind', self::DECISIONS)->where('source_id', $old)->value('kind');
    }

    /** @return array<int, string> old id => what was decided */
    public function decisions(): array
    {
        return DB::table('import_map')->where('source', $this->source)->whereIn('kind', self::DECISIONS)->pluck('kind', 'source_id')->all();
    }

    public function decide(int $old, int $tag, string $kind): void
    {
        DB::table('import_map')->where('source', $this->source)->whereIn('kind', self::DECISIONS)->where('source_id', $old)->delete();
        DB::table('import_map')->insert(['source' => $this->source, 'kind' => $kind, 'source_id' => $old, 'target_id' => $tag]);
    }

    /**
     * The tag for an area: the one with that address when there is one, else a new one. An area guests couldn't read never
     * joins a tag more people can see here: it gets a tag of its own, for admins only. Call it in a transaction, so the tag
     * is never there without its permissions.
     *
     * @param  array{name: string, slug: string, parent_id?: ?int, color?: string, description?: ?string, position?: int}  $tag
     */
    public function tag(array $tag, bool $closed): int
    {
        $this->makeRoom();
        $same = Tag::query()->where('slug', $tag['slug'])->first();
        // An open area joins a tag that isn't open here when the owner made it so, not when it's another area of this import.
        if ($same !== null && ($closed ? $this->permissions->onlySeenBy(TagPermissions::ADMINS, $same) : ! DB::table('import_map')->where(['source' => $this->source, 'kind' => self::CLOSED, 'target_id' => $same->id])->exists())) {
            return $same->id;
        }
        if ($same !== null) {
            $base = Str::limit($tag['slug'], 48, '').($closed ? '-private' : '-open');
            $tag = ['name' => $closed ? mb_substr($tag['name'], 0, 50).' (private)' : $tag['name'], 'slug' => $base] + $tag;
            for ($i = 2; Tag::query()->where('slug', $tag['slug'])->exists(); $i++) {
                $tag['slug'] = $base.'-'.$i;
            }
        }
        $id = (int) DB::table('tags')->insertGetId($tag + ['created_at' => now(), 'updated_at' => now()]);
        if ($closed) {
            $this->permissions->write(null, Tag::query()->findOrFail($id), array_fill_keys(array_keys(TagPermissions::CHOICES), TagPermissions::ADMINS));
        }

        return $id;
    }

    /** A forum that comes over brings its own boards. The "General" of a new site goes then, unless somebody has used or changed it. */
    private function makeRoom(): void
    {
        $settings = app(Settings::class);
        if (! is_int($first = $settings->get(self::FIRST_TAG))) {
            return;
        }
        $settings->forget(self::FIRST_TAG);
        $tag = Tag::query()->find($first);
        if ($tag !== null && $tag->updated_at?->equalTo($tag->created_at) && ! $this->picked($first)) {
            $tag->delete();
        }
    }

    /**
     * Has somebody picked this tag for anything: a discussion, a tag inside it, a follower, a channel, or where mentions, emails and
     * the helper's answers go, or on a built page? They'd stop without a word. The database names every table that points to a tag, an
     * extension's too.
     */
    private function picked(int $tag): bool
    {
        $settings = app(Settings::class);
        [$mail, $helper] = [(array) $settings->get(MailIn::KEY), (array) $settings->get(Setup::KEY)];
        $named = [$settings->get('federation.mention_tag'), $mail['start_tag'] ?? null, ...(array) ($helper['places'] ?? []), ...DB::table('prefixes')->whereNotNull('tag_ids')->pluck('tag_ids')->flatMap(fn ($ids) => (array) json_decode((string) $ids, true))];
        if (in_array($tag, array_map(intval(...), array_filter($named, is_numeric(...))), true) || app(Pages::class)->usesTag($tag)) {
            return true;
        }
        $prefix = DB::getTablePrefix();
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), false) as $table) {
            if (! str_starts_with($table, $prefix)) {
                continue;
            }
            foreach (Schema::getForeignKeys($table = substr($table, strlen($prefix))) as $fk) {
                if ($fk['foreign_table'] === $prefix.'tags' && DB::table($table)->where($fk['columns'][0], $tag)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The tag for discussions without an area: "Imported", or one for admins only when it isn't sure that guests could read them. */
    public function fallback(bool $closed): int
    {
        $known = DB::table('import_map')->where('source', $this->source)->where('kind', 'fallback')->where('source_id', self::FALLBACK[$closed ? self::CLOSED : self::OPEN])->value('target_id');
        if ($known && Tag::query()->whereKey($known)->exists()) {
            return (int) $known;
        }

        return DB::transaction(function () use ($closed): int {
            $id = $this->tag($closed ? ['name' => 'Imported (private)', 'slug' => 'imported-private', 'position' => 999] : ['name' => 'Imported', 'slug' => 'imported', 'position' => 999], $closed);
            DB::table('import_map')->updateOrInsert(['source' => $this->source, 'kind' => 'fallback', 'source_id' => self::FALLBACK[$closed ? self::CLOSED : self::OPEN]], ['target_id' => $id]);

            return $id;
        });
    }

    /**
     * Discussions an earlier import put in a tag that's open here, though guests couldn't read them there: into the closed
     * one, and that one is what decides who can read them.
     *
     * @param  iterable<int>  $old  the discussions' old ids
     */
    public function move(iterable $old, int $from, int $to): void
    {
        foreach (collect($old)->chunk(500) as $some) {
            $ids = $this->here($some, $from)->pluck('post_id')->all();
            DB::table('post_tag')->where('tag_id', $from)->whereIn('post_id', $ids)->delete();
            DB::table('post_tag')->whereIn('post_id', $ids)->update(['is_primary' => false]);
            DB::table('post_tag')->insertOrIgnore(array_map(fn ($id) => ['post_id' => $id, 'tag_id' => $to, 'is_primary' => true], $ids));
            foreach (Post::query()->whereKey($ids)->get() as $post) {
                $post->timestamps = false;
                $post->forceFill(['main_tag_id' => $to])->save(); // one by one: search listens to it
            }
        }
        RecallPosts::soon(); // what went out to other networks while it was open is taken back
    }

    /**
     * How many of these discussions are in this tag here.
     *
     * @param  iterable<int>  $old  their old ids
     */
    public function count(iterable $old, int $tag): int
    {
        return (int) collect($old)->chunk(500)->sum(fn (Collection $some) => $this->here($some, $tag)->count());
    }

    /** @param Collection<int, int> $old */
    private function here(Collection $old, int $tag): Builder
    {
        return DB::table('post_tag')->where('tag_id', $tag)
            ->whereIn('post_id', DB::table('import_map')->select('target_id')->where('source', $this->source)->where('kind', 'discussion')->whereIn('source_id', $old->all()));
    }

    /**
     * The tags this source's closed areas became.
     *
     * @return Collection<int, Tag>
     */
    public function closed(): Collection
    {
        return Tag::query()->whereIn('id', DB::table('import_map')->select('target_id')->where('source', $this->source)
            ->where(fn ($q) => $q->where('kind', self::CLOSED)->orWhere(fn ($q) => $q->where('kind', 'fallback')->where('source_id', self::FALLBACK[self::CLOSED]))))
            ->orderBy('position')->orderBy('name')->get();
    }

    /**
     * Tags an import brought before it looked at who could read them, that more than staff can see here.
     *
     * @return Collection<int, Tag>
     */
    public static function unchecked(): Collection
    {
        $tags = self::undecided()->pluck('target_id')->all();
        foreach (self::uncheckedFallbacks() as $tag) {
            $tags[] = $tag;
        }
        if ($tags === []) {
            return collect();
        }
        $permissions = app(TagPermissions::class);

        return Tag::query()->whereIn('id', array_unique($tags))->orderBy('position')->orderBy('name')->get()
            ->reject(fn (Tag $t) => $permissions->onlySeenBy(TagPermissions::STAFF, $t) || $permissions->onlySeenBy(TagPermissions::ADMINS, $t))->values();
    }

    /** The owner looked at them: nothing changes, and nobody asks again. */
    public static function check(User $by): void
    {
        $tags = self::unchecked()->pluck('name')->all();
        DB::transaction(function (): void {
            $rows = self::undecided()->get(['m.source', 'm.source_id', 'm.target_id'])
                ->map(fn ($r) => ['source' => $r->source, 'kind' => self::CHECKED, 'source_id' => $r->source_id, 'target_id' => $r->target_id])->all();
            foreach (self::uncheckedFallbacks() as $source => $tag) {
                $rows[] = ['source' => $source, 'kind' => 'fallback', 'source_id' => self::FALLBACK[self::OPEN], 'target_id' => $tag];
            }
            foreach (array_chunk($rows, 500) as $some) {
                DB::table('import_map')->insertOrIgnore($some);
            }
        });
        app(AuditLog::class)->record($by, 'import.checked', null, null, ['tags' => array_slice($tags, 0, 200)]);
    }

    /** Whether something of this source came over before it was looked at. */
    public function hasUndecided(): bool
    {
        return self::undecided()->where('m.source', $this->source)->exists();
    }

    /** @return Builder */
    private static function undecided()
    {
        return DB::table('import_map as m')->whereIn('m.source', array_keys(ImportSource::SOURCES))->where('m.kind', 'tag')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('import_map as d')->whereColumn('d.source', 'm.source')->whereColumn('d.source_id', 'm.source_id')->whereIn('d.kind', self::DECISIONS));
    }

    /**
     * "Imported", for each source that put discussions there before it was looked at whether guests could read them.
     *
     * @return array<string, int>
     */
    private static function uncheckedFallbacks(): array
    {
        $imported = (int) DB::table('tags')->where('slug', 'imported')->value('id');
        if ($imported === 0) {
            return [];
        }
        $known = DB::table('import_map')->whereIn('source', array_keys(ImportSource::SOURCES))->where('kind', 'fallback')->where('source_id', self::FALLBACK[self::OPEN])->pluck('source')->all();

        return DB::table('import_map as m')->join('post_tag as pt', 'pt.post_id', '=', 'm.target_id')->where('pt.tag_id', $imported)
            ->whereIn('m.source', array_values(array_diff(array_keys(ImportSource::SOURCES), $known)))->where('m.kind', 'discussion')
            ->distinct()->pluck('m.source')->mapWithKeys(fn ($s) => [(string) $s => $imported])->all();
    }
}
