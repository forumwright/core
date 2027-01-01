<?php

namespace Forumwright\Import;

use Carbon\CarbonImmutable;
use Closure;
use Forumwright\Content\RichText;
use Forumwright\Forum\TagPermissions;
use Forumwright\Links\SafeFetcher;
use Forumwright\Members\Avatars;
use Forumwright\Members\RetiredHandles;
use Forumwright\Models\Post;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Notifications\Mentions;
use Forumwright\Settings\Settings;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Shared by every importer (Flarum, phpBB, XenForo, Discourse): the map of what came over (so a re-run resumes
 * and catches up without doubles), the run in batches, the status, handles, and the counts worked out again at the
 * end. Each source reads its own tables in its stage methods. Nothing goes through posting: no spam checks,
 * notifications or federation for old content.
 */
abstract class ForumImporter
{
    public const SOURCE = '';

    public const STAGES = ['users', 'staff', 'tags', 'discussions', 'replies', 'likes', 'answers', 'polls', 'counts', 'avatars'];

    public const CHUNK = 500;

    /** @var array<string, int> More counts a stage brings besides its own (a course stage's lessons and enrollments). */
    protected array $tally = [];

    /** @var array{string, int}|null The post an earlier run died on, and how often. */
    private ?array $stopped = null;

    public const STATUS = 'forumwright:import:status';

    private const STARTED = 'import.started_at';

    /** For areas that had no color of their own, as most forums' don't: dark enough for white words on them. */
    private const COLORS = ['#2f6fe8', '#0a7a55', '#b4510a', '#a02468', '#6a35dc', '#0a6e8c', '#8a5200', '#b42318'];

    /** How many posts that came over as plain text, or cut, are kept to show. */
    public const LISTED = 200;

    /** @var array<string, array<int, int>> kind => old id => new id, filled as needed */
    protected array $map = [];

    /** @var array<int, array{name: ?string, parent: ?int}>|null */
    private ?array $areas = null;

    /** @var array<int, true> the old ids of the areas guests could read, as far as the area itself says */
    private array $readable = [];

    /** @var array<int, string>|null what was decided for each area, once they are all over */
    private ?array $decisions = null;

    /** @var array<int, string>|null who can see each tag here */
    private ?array $seenBy = null;

    /** @var array<int, true> old ids of the staff of the whole community */
    private array $everywhere = [];

    /** @var array<string, bool> */
    private array $columns = [];

    /** @param array<string, mixed> $options */
    public function __construct(protected readonly Connection $old, protected readonly array $options = []) {}

    /**
     * The old forum's size, to check the connection and show what's coming.
     *
     * @return array<string, int>
     */
    abstract public function survey(): array;

    /**
     * Every area of the old forum: its old id => its name (null for one that doesn't come over, but holds others) and the one it's in.
     *
     * @return array<int, array{name: ?string, parent: ?int}>
     */
    abstract protected function areas(): array;

    /**
     * The areas guests can read there, each judged by itself. Only those the old forum clearly says so of: whatever is left out
     * comes over for admins only.
     *
     * @return list<int>
     */
    abstract protected function openAreas(): array;

    /** Whether the old community was private as a whole: nobody could see anything of it without signing in. */
    public function privateAsAWhole(): bool
    {
        return false;
    }

    /**
     * Who had a say over a part of the old community only. They don't get a role here, which would be for all of it: the owner
     * sees who they are. "admin": an admin who wasn't allowed everything.
     *
     * @return array<int, array{admin: bool, areas: list<int>}> old user id => what of
     */
    protected function partStaff(): array
    {
        return [];
    }

    /** Whether guests can read a discussion there that has no area. */
    protected function openWithoutArea(): bool
    {
        return false;
    }

    /**
     * The old ids of the discussions in an area (0: in none), to put right what an earlier import left open.
     *
     * @return iterable<int>
     */
    protected function discussionsIn(int $area): iterable
    {
        return [];
    }

    abstract protected function users(): int;

    abstract protected function staff(): int;

    abstract protected function tags(): int;

    abstract protected function discussions(): int;

    abstract protected function replies(): int;

    abstract protected function likes(): int;

    abstract protected function answers(): int;

    abstract protected function polls(): int;

    abstract protected function avatars(): int;

    /** Run one batch of the current stage. Returns false once everything is done. */
    public function step(): bool
    {
        $status = self::status();
        $stage = $status['stage'] ?? static::STAGES[0];
        if ($stage === 'done') {
            return false;
        }
        $tags = array_search('tags', static::STAGES, true);
        if ($tags !== false && ! ($status['areas'] ?? false) && array_search($stage, static::STAGES, true) > $tags && $this->places()->hasUndecided()) {
            $stage = 'tags'; // begun before anyone looked at who could read the areas: that comes first, then it goes on
            $status['stage'] = $stage;
            Cache::forever(self::STATUS, $status);
        }
        $n = match ($stage) {
            'users' => $this->users(), 'staff' => $this->staff(), 'tags' => $this->tags(), 'discussions' => $this->discussions(),
            'replies' => $this->replies(), 'likes' => $this->likes(), 'answers' => $this->answers(), 'polls' => $this->polls(),
            'counts' => $this->counts(), 'avatars' => $this->avatars(),
            default => $this->extra($stage),
        };
        $status = self::status(); // what's listed during the batch is in it
        if ($stage === 'staff') {
            $status['part_staff'] = $this->listPartStaff();
        }
        if ($stage === 'tags') {
            $this->withoutArea();
            $status['areas'] = true;
        }
        $status['counts'][$stage] = ($status['counts'][$stage] ?? 0) + ($stage === 'tags' ? 0 : $n); // tags are counted where they're made
        foreach ($this->tally as $what => $more) {
            $status['counts'][$what] = ($status['counts'][$what] ?? 0) + $more;
        }
        $this->tally = [];
        @unlink(self::note());
        if (! $this->more($stage, $n) || in_array($stage, ['staff', 'answers', 'counts'], true)) {
            $next = array_search($stage, static::STAGES, true) + 1;
            $status['stage'] = static::STAGES[$next] ?? 'done';
            if ($status['stage'] === 'done') {
                $status['finished_at'] = now()->toIso8601String();
            }
        }
        $status['at'] = now()->getTimestamp(); // the page can tell one that's slow from one that stopped
        Cache::forever(self::STATUS, $status);

        return $status['stage'] !== 'done';
    }

    /** @return array<string, mixed> */
    public static function status(): array
    {
        return (array) Cache::get(self::STATUS, ['stage' => static::STAGES[0], 'counts' => []]);
    }

    /**
     * Keep a post to show at the end: it came over as plain text ("plain") or the database had no room for all of it ("cut").
     * Written at once, before the post itself: if PHP stops later in this batch, the next run skips the posts that are in.
     */
    private function listed(string $how, string $post): void
    {
        $status = self::status();
        $posts = $status[$how] ?? [];
        if (count($posts) < self::LISTED && ! in_array($post, $posts, true)) {
            Cache::forever(self::STATUS, [$how => [...$posts, $post]] + $status);
        }
    }

    /**
     * "12", and when the list is full "200 or more".
     *
     * @param  list<string>  $posts
     */
    public static function many(array $posts): string
    {
        return count($posts).(count($posts) >= self::LISTED ? ' or more' : '');
    }

    /** Start a run from the top, noting which source it reads (so the page shows that run's stages, whatever is picked since). */
    public static function restart(string $source = ''): void
    {
        Cache::deleteMultiple([self::widening('posts'), self::widening('replies')]);
        Cache::forever(self::STATUS, ['stage' => static::STAGES[0], 'counts' => [], 'source' => $source, 'started_at' => now()->toIso8601String()]);
        app(Settings::class)->set(self::STARTED, now()->toIso8601String());
    }

    /** When the last import started: what's older was written in the old forum. A setting, since the status goes with any cache:clear. */
    public static function lastStarted(): ?CarbonImmutable
    {
        $settings = app(Settings::class);
        $at = $settings->get(self::STARTED);
        if ($at === null && isset(self::status()['started_at'])) { // imported before this was kept: from the status, while it's there
            $settings->set(self::STARTED, $at = (string) self::status()['started_at']);
        }

        return $at === null ? null : CarbonImmutable::parse((string) $at);
    }

    /** Whether the stage has more to do: a full batch means yes (an API reader knows from its pages instead). */
    protected function more(string $stage, int $n): bool
    {
        return $n >= static::CHUNK;
    }

    /** A stage of a reader's own, beyond the shared ones (Circle's courses). */
    protected function extra(string $stage): int
    {
        return 0;
    }

    /** Replies, scores, last activity and tag counts, worked out again from what's here now. */
    protected function counts(): int
    {
        $ids = DB::table('import_map')->where('source', static::SOURCE)->where('kind', 'discussion')->pluck('target_id')->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (DB::table('posts')->whereIn('id', $chunk)->get(['id', 'created_at']) as $p) {
                $replies = DB::table('replies')->where('post_id', $p->id)->whereNull('hidden_at');
                $score = DB::table('votes')->where('subject_type', 'post')->where('subject_id', $p->id)->count();
                DB::table('posts')->where('id', $p->id)->update([
                    'replies_count' => (clone $replies)->count(),
                    'last_reply_at' => (clone $replies)->max('created_at') ?? $p->created_at,
                    'score' => $score,
                    'hot_rank' => Post::hotRank($score, Carbon::parse($p->created_at)),
                ]);
            }
        }
        $replyIds = DB::table('import_map')->where('source', static::SOURCE)->where('kind', 'reply')->where('target_id', '>', 0)->pluck('target_id')->all();
        foreach (array_chunk($replyIds, 1000) as $chunk) {
            foreach (DB::table('votes')->where('subject_type', 'reply')->whereIn('subject_id', $chunk)->groupBy('subject_id')->selectRaw('subject_id, count(*) as n')->get() as $v) {
                DB::table('replies')->where('id', $v->subject_id)->update(['score' => (int) $v->n]);
            }
        }
        foreach (DB::table('tags')->pluck('id') as $tag) {
            DB::table('tags')->where('id', $tag)->update(['discussions_count' => DB::table('post_tag')->where('tag_id', $tag)->count()]);
        }

        return count($ids);
    }

    protected function handleFor(string $username): string
    {
        $base = substr(trim((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower(str_replace('-', '_', $username))), '_'), 0, 26);
        if (strlen($base) < 3) {
            $base = str_pad($base, 3, '0');
        }
        $handle = $base;
        for ($i = 2; DB::table('users')->where('handle', $handle)->exists() || RetiredHandles::has($handle); $i++) {
            $handle = substr($base, 0, 26).'_'.$i;
        }

        return $handle;
    }

    /**
     * The areas that come over for admins only, by name, before anything is imported.
     *
     * @return list<string>
     */
    public function closedAreas(): array
    {
        $names = [];
        foreach ($this->read() as $id => $area) {
            if ($area['name'] !== null && $this->closed($id)) {
                $names[] = $area['name'];
            }
        }

        return $names;
    }

    /**
     * What a run takes out of tags that are open here, because guests couldn't read it there: an earlier version left it open.
     *
     * @return array{count: int, from: list<string>} how many discussions, and the tags they're in
     */
    public function moving(): array
    {
        $places = $this->places();
        [$count, $from] = [0, []];
        foreach ($this->read() as $id => $area) {
            if (($have = $this->target('tag', $id)) !== null && $this->leaves($id, $have) && ($n = $places->count($this->discussionsIn($id), $have)) > 0) {
                [$count, $from[]] = [$count + $n, $have];
            }
        }
        if (($imported = $this->openFallback()) !== null && ($n = $places->count($this->discussionsIn(0), $imported)) > 0) {
            [$count, $from[]] = [$count + $n, $imported];
        }

        return ['count' => $count, 'from' => array_values(Tag::query()->whereKey(array_unique($from))->orderBy('position')->orderBy('name')->pluck('name')->all())];
    }

    /** Whether what came from an area leaves the tag it's in here: closed there, open here, and nobody has decided about it. */
    private function leaves(int $area, int $tag): bool
    {
        return $this->closed($area) && ! in_array($this->places()->decision($area), [ImportedAreas::CLOSED, ImportedAreas::CHECKED], true) && ! $this->isClosedHere($tag);
    }

    private function isClosedHere(int $tag): bool
    {
        $permissions = app(TagPermissions::class);

        return ($here = Tag::query()->find($tag)) !== null && ($permissions->onlySeenBy(TagPermissions::ADMINS, $here) || $permissions->onlySeenBy(TagPermissions::STAFF, $here));
    }

    /**
     * Who had a say over a part of the old community only, by member here.
     *
     * @return list<array{user: int, admin: bool, areas: list<string>}>
     */
    private function listPartStaff(): array
    {
        $list = [];
        foreach (($this->options['keep_staff'] ?? true) ? $this->partStaff() : [] as $old => $what) {
            if (count($list) < self::LISTED && ! isset($this->everywhere[$old]) && ($user = $this->target('user', $old)) !== null) {
                $areas = array_filter(array_map(fn (int $id) => $this->read()[$id]['name'] ?? null, array_unique($what['areas'])));
                $list[] = ['user' => $user, 'admin' => $what['admin'], 'areas' => array_slice($areas, 0, 20)];
            }
        }

        return $list;
    }

    /** @return array<int, array{name: ?string, parent: ?int}> */
    private function read(): array
    {
        if ($this->areas === null) {
            $this->areas = $this->areas();
            try {
                $this->readable = array_fill_keys($this->openAreas(), true);
            } catch (QueryException $e) { // a table that isn't there, or that this user may not read: then nobody can tell
                report($e);
                $this->readable = [];
            }
        }

        return $this->areas;
    }

    /** Whether an area comes over for admins only: guests can't read it or one it's in, or it can't be told. */
    private function closed(int $area): bool
    {
        $areas = $this->read();
        for ($i = 0; $i < 100; $i++) {
            if (! isset($areas[$area], $this->readable[$area])) {
                return true;
            }
            if ($areas[$area]['parent'] === null) {
                return false;
            }
            $area = $areas[$area]['parent'];
        }

        return true;
    }

    private function places(): ImportedAreas
    {
        return new ImportedAreas(static::SOURCE, app(TagPermissions::class));
    }

    /** Discussions without an area that an earlier import put in "Imported", when guests couldn't read them there. */
    private function withoutArea(): void
    {
        if (($imported = $this->openFallback()) !== null && ($old = collect($this->discussionsIn(0)))->isNotEmpty()) {
            $this->places()->move($old, $imported, $this->places()->fallback(true));
        }
    }

    /** "Imported", when an earlier version put discussions there that guests couldn't read, and nobody has looked at it since. */
    private function openFallback(): ?int
    {
        $imported = DB::table('tags')->where('slug', 'imported')->value('id');

        return $imported === null || $this->openWithoutArea() || DB::table('import_map')->where('source', static::SOURCE)->where('kind', 'fallback')->exists() ? null : (int) $imported;
    }

    /**
     * A discussion's tags. Who can read it is what its main tag says, so an area guests couldn't read there comes first, also
     * when the owner checked it here since; of several, the one the fewest can see here. Then in the order given. With an area
     * that isn't known, or without any, it goes where only admins see it, unless guests could read it.
     *
     * @param  list<int>  $areas  old ids, the main one first
     */
    protected function place(int $post, array $areas): void
    {
        $this->decisions ??= $this->places()->decisions();
        $this->seenBy ??= app(TagPermissions::class)->seenBy();
        $closed = $areas === [] && ! $this->openWithoutArea();
        $first = $rest = [];
        foreach ($areas as $area) {
            $tag = $this->target('tag', $area);
            $decided = $this->decisions[$area] ?? null;
            if ($tag === null || $decided === null) {
                $closed = true;
            }
            if ($tag !== null && ($decided === ImportedAreas::CLOSED || ($decided === ImportedAreas::CHECKED && $this->closed($area)))) {
                $first[] = $tag;
            } elseif ($tag !== null) {
                $rest[] = $tag;
            }
        }
        usort($first, fn (int $a, int $b) => array_search($this->seenBy[$b] ?? '', TagPermissions::LEVELS, true) <=> array_search($this->seenBy[$a] ?? '', TagPermissions::LEVELS, true));
        if ($first === [] && ($closed || $rest === [])) {
            $first[] = $this->places()->fallback($closed);
        }
        $tags = array_values(array_unique([...$first, ...$rest]));
        DB::table('posts')->where('id', $post)->update(['main_tag_id' => $tags[0]]);
        foreach ($tags as $i => $tag) {
            DB::table('post_tag')->insertOrIgnore(['post_id' => $post, 'tag_id' => $tag, 'is_primary' => $i === 0]);
        }
    }

    protected function t(string $table): Builder
    {
        return $this->old->table($table);
    }

    protected function has(string $table): bool
    {
        return $this->old->getSchemaBuilder()->hasTable($table);
    }

    protected function column(string $table, string $column): bool
    {
        return $this->columns[$table.'.'.$column] ??= $this->has($table) && $this->old->getSchemaBuilder()->hasColumn($table, $column);
    }

    protected function last(string $kind): int
    {
        return (int) DB::table('import_map')->where('source', static::SOURCE)->where('kind', $kind)->max('source_id');
    }

    protected function target(string $kind, int $old): ?int
    {
        if (! isset($this->map[$kind])) {
            $this->map[$kind] = DB::table('import_map')->where('source', static::SOURCE)->where('kind', $kind)->pluck('target_id', 'source_id')->map(fn ($x) => (int) $x)->all();
        }
        $id = $this->map[$kind][$old] ?? null;

        return $id ?: null;
    }

    /** @param bool $made an account this run made, not one that was here already */
    protected function remember(string $kind, int $old, int $new, bool $made = false): void
    {
        DB::table('import_map')->insertOrIgnore(['source' => static::SOURCE, 'kind' => $kind, 'source_id' => $old, 'target_id' => $new, 'made_at' => $made ? now() : null]);
        $this->map[$kind][$old] = $new;
    }

    /**
     * A member, unless one with this email is here already (then they're matched). The password is a bcrypt hash
     * that works as is, or ['legacy' => [...]] for LegacyPasswords.
     *
     * @param  array{username: string, name?: ?string, email: string, verified: bool, password?: ?string, legacy?: array<string, mixed>|null, created_at?: mixed, last_seen_at?: mixed, suspended?: ?string}  $u
     */
    protected function member(int $oldId, array $u): void
    {
        if ($this->target('user', $oldId)) {
            return;
        }
        $email = mb_strtolower(trim($u['email']));
        $existing = $email !== '' ? User::query()->where('email', $email)->value('id') : null;
        if ($existing) {
            $this->remember('user', $oldId, (int) $existing);

            return;
        }
        $created = $u['created_at'] ?? now();
        $password = ! empty($u['legacy']) ? LegacyPasswords::columns($u['legacy'])
            : ['password' => str_starts_with((string) ($u['password'] ?? ''), '$2') ? (string) $u['password'] : LegacyPasswords::nobodys()];
        $row = $password + [
            'handle' => $this->handleFor($u['username']),
            'display_name' => mb_substr((string) (($u['name'] ?? '') ?: $u['username']), 0, 80),
            'email' => $email !== '' ? $email : 'imported-'.static::SOURCE.'-'.$oldId.'@invalid.example',
            'email_verified_at' => $u['verified'] ? $created : null,
            'trust_level' => $u['verified'] ? 1 : 0,
            'suspended_at' => ! empty($u['suspended']) ? now() : null,
            'suspended_reason' => ! empty($u['suspended']) ? mb_substr((string) $u['suspended'], 0, 255) : null,
            'last_seen_at' => $u['last_seen_at'] ?? null,
            'created_at' => $created, 'updated_at' => now(),
        ];
        DB::transaction(fn () => $this->remember('user', $oldId, DB::table('users')->insertGetId($row), made: true));
    }

    /** 'admin' or 'moderator' for an imported member who was that for the whole community, when the import keeps staff. */
    protected function role(int $oldUserId, string $key): int
    {
        $this->everywhere[$oldUserId] = true;
        if (! ($this->options['keep_staff'] ?? true) || ! ($uid = $this->target('user', $oldUserId))) {
            return 0;
        }
        $role = DB::table('roles')->where('key', $key)->value('id');

        return $role ? DB::table('role_user')->insertOrIgnore(['role_id' => $role, 'user_id' => $uid, 'created_at' => now()]) : 0;
    }

    /** A category or forum, as a tag (matched by slug when the tag is here already). */
    protected function tag(int $oldId, string $name, ?int $oldParent, ?string $color = null, ?string $description = null, int $position = 0, ?string $slug = null): void
    {
        [$places, $have, $closed] = [$this->places(), $this->target('tag', $oldId), $this->closed($oldId)];
        if ($have !== null) {
            $decided = $places->decision($oldId);
            if (! $this->leaves($oldId, $have)) {
                if ($decided === null || ($closed && $decided === ImportedAreas::OPEN)) {
                    $places->decide($oldId, $have, $closed ? ImportedAreas::CLOSED : ImportedAreas::OPEN);
                }

                return; // it's here, and what the owner has made of it since stays
            }
        }
        DB::transaction(function () use ($oldId, $name, $oldParent, $color, $description, $position, $slug, $have, $closed, $places): void {
            $id = $places->tag([
                'parent_id' => $oldParent ? $this->target('tag', $oldParent) : null, 'name' => mb_substr($name, 0, 60), 'slug' => rtrim(substr(Str::slug($slug ?: $name), 0, 60), '-') ?: 'tag-'.$oldId,
                'color' => preg_match('/^#?[0-9a-f]{6}$/i', (string) $color) ? '#'.ltrim(strtolower((string) $color), '#') : self::COLORS[$oldId % count(self::COLORS)],
                'description' => $description ? mb_substr(strip_tags($description), 0, 255) : null, 'position' => max(0, $position),
            ], $closed);
            if ($have !== null) { // closed there, open here since an earlier import: what came from it goes to a tag of its own
                DB::table('import_map')->where(['source' => static::SOURCE, 'kind' => 'tag', 'source_id' => $oldId])->update(['target_id' => $id]);
                $places->move($this->discussionsIn($oldId), $have, $id);
            }
            $this->remember('tag', $oldId, $id);
            $places->decide($oldId, $id, $closed ? ImportedAreas::CLOSED : ImportedAreas::OPEN);
        });
        $this->tally['tags'] = ($this->tally['tags'] ?? 0) + 1;
    }

    /**
     * A discussion with its opening post's text, under its tags (the first given is the main one).
     *
     * @param  array{title: string, user: int, body: string, created_at: mixed, last_at?: mixed, pinned?: bool, locked?: bool, hidden?: bool, edited_at?: mixed}  $d
     * @param  list<int>  $oldTags  every area it was in there, known here or not
     */
    protected function discussion(int $oldId, array $d, array $oldTags, ?int $oldFirstPost = null): ?int
    {
        if ($id = $this->target('discussion', $oldId)) {
            return $id;
        }
        $created = $d['created_at'] ?? now();

        return $this->insert('posts', 'discussion '.$oldId, [
            'group_id' => null, 'user_id' => $this->target('user', $d['user']), 'kind' => Post::THREAD,
            'title' => mb_substr($d['title'], 0, 160), 'body' => $d['body'],
            'score' => 0, 'replies_count' => 0, 'hot_rank' => 0, 'last_reply_at' => $d['last_at'] ?? $created,
            'pinned_at' => ! empty($d['pinned']) ? $created : null, 'pinned' => ! empty($d['pinned']), 'locked_at' => ! empty($d['locked']) ? $created : null,
            'hidden_at' => ! empty($d['hidden']) ? now() : null, 'hidden_reason' => ! empty($d['hidden']) ? 'hidden on the old forum' : null,
            'edited_at' => $d['edited_at'] ?? null, 'created_at' => $created, 'updated_at' => now(),
        ], function (int $id) use ($oldId, $oldFirstPost, $oldTags): void {
            $this->remember('discussion', $oldId, $id);
            if ($oldFirstPost !== null) {
                $this->remember('first_post', $oldFirstPost, $id);
            }
            $this->place($id, $oldTags);
        });
    }

    /**
     * Add it, however long it is. Nobody can write here what doesn't fit a TEXT column (64 KB on MySQL), but an old forum may
     * have it: the column grows the first time that happens. When it can't, the text comes over cut, and is listed.
     * What has to be known about it is noted in one go with it: PHP can stop at any moment, and a run after that would add it again.
     *
     * @param  array<string, mixed>  $row
     * @param  Closure(int): void  $note
     */
    protected function insert(string $table, string $what, array $row, Closure $note): int
    {
        $row['search_text'] = RichText::forSearch($row['body']);
        if (strlen($row['body']) > RichText::FITS && ! $this->holdsLong($table)) {
            $this->listed('cut', $what);
            for ($keep = RichText::FITS; strlen($row['body']) > RichText::FITS; $keep -= 5_000) { // an & takes five in HTML
                $row['body'] = '<p>'.str_replace("\n", '<br>', e(mb_strcut($row['search_text'], 0, $keep))).'…</p>';
            }
        }

        return DB::transaction(function () use ($table, $row, $note): int {
            $id = DB::table($table)->insertGetId($row);
            $note($id);

            return $id;
        });
    }

    /**
     * Whether a text over 64 KB fits, after making room for it. The database's user may not be allowed to change a table, and on
     * a big one it may take longer than PHP has: then it isn't tried a second time.
     */
    private function holdsLong(string $table): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return true;
        }
        $body = collect(Schema::getColumns($table))->firstWhere('name', 'body');
        if (($body['type_name'] ?? '') !== 'text') {
            return true;
        }
        $tried = self::widening($table);
        if (! Cache::add($tried, 1, now()->addDay())) {
            return false;
        }
        try {
            Schema::table($table, function (Blueprint $t) use ($body): void {
                $column = $t->mediumText('body')->nullable($body['nullable'])->change(); // what isn't said again here is lost
                if ($body['collation'] !== null) {
                    $column->collation($body['collation']);
                }
                if ((string) $body['comment'] !== '') {
                    $column->comment($body['comment']);
                }
            });

            return true;
        } catch (QueryException $e) {
            report($e);

            return false;
        } finally {
            Cache::forget($tried); // still there only when PHP was stopped in the middle
        }
    }

    private static function widening(string $table): string
    {
        return 'forumwright:import:widening:'.$table;
    }

    /** @param array{user: int, body: string, created_at: mixed, hidden?: bool, edited_at?: mixed} $r */
    protected function reply(int $oldId, int $post, array $r): void
    {
        if ($this->target('reply', $oldId) !== null || isset($this->map['reply'][$oldId])) {
            return;
        }
        $this->insert('replies', 'reply '.$oldId, [
            'post_id' => $post, 'user_id' => $this->target('user', $r['user']), 'parent_id' => null,
            'body' => $r['body'], 'score' => 0, 'children_count' => 0,
            'hidden_at' => ! empty($r['hidden']) ? now() : null, 'hidden_reason' => ! empty($r['hidden']) ? 'hidden on the old forum' : null,
            'edited_at' => $r['edited_at'] ?? null, 'created_at' => $r['created_at'] ?? now(), 'updated_at' => now(),
        ], fn (int $id) => $this->remember('reply', $oldId, $id));
    }

    /** A like or positive reaction on an old post: an upvote on the discussion (its first post) or the reply. */
    protected function vote(int $oldPostId, int $oldUserId, mixed $at = null): void
    {
        $uid = $this->target('user', $oldUserId);
        $post = $this->target('first_post', $oldPostId);
        $reply = $post ? null : $this->target('reply', $oldPostId);
        if ($uid && ($post || $reply)) {
            DB::table('votes')->insertOrIgnore(['subject_type' => $post ? 'post' : 'reply', 'subject_id' => $post ?: $reply, 'user_id' => $uid, 'created_at' => $at ?? now()]);
        }
    }

    /**
     * A poll on a discussion: options (old id => text) and votes ([old option id, old user id]).
     *
     * @param  array<int, string>  $options
     * @param  list<array{int, int}>  $votes
     */
    protected function poll(int $oldId, int $post, string $question, array $options, array $votes, int $max = 1, bool $public = false, mixed $endsAt = null): void
    {
        DB::transaction(fn () => $this->addPoll($oldId, $post, $question, $options, $votes, $max, $public, $endsAt)); // its votes too, or none of it
    }

    /**
     * @param  array<int, string>  $options
     * @param  list<array{int, int}>  $votes
     */
    private function addPoll(int $oldId, int $post, string $question, array $options, array $votes, int $max, bool $public, mixed $endsAt): void
    {
        if (isset($this->map['poll'][$oldId]) || $this->target('poll', $oldId) || DB::table('polls')->where('post_id', $post)->exists() || count($options) < 2) {
            $this->remember('poll', $oldId, 0);

            return;
        }
        $pid = DB::table('polls')->insertGetId(['post_id' => $post, 'question' => mb_substr($question, 0, 200), 'max_choices' => max(1, min(count($options), $max)),
            'public_votes' => $public, 'ends_at' => $endsAt, 'voters_count' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $optionMap = [];
        $i = 0;
        foreach (array_slice($options, 0, 10, true) as $oldOpt => $text) {
            $optionMap[$oldOpt] = DB::table('poll_options')->insertGetId(['poll_id' => $pid, 'text' => mb_substr(strip_tags($text), 0, 120), 'position' => $i++, 'votes_count' => 0]);
        }
        foreach ($votes as [$oldOpt, $oldUser]) {
            if (($oid = $optionMap[$oldOpt] ?? null) && ($uid = $this->target('user', $oldUser))) {
                DB::table('poll_votes')->insertOrIgnore(['poll_id' => $pid, 'option_id' => $oid, 'user_id' => $uid, 'created_at' => now()]);
            }
        }
        foreach ($optionMap as $oid) {
            DB::table('poll_options')->where('id', $oid)->update(['votes_count' => DB::table('poll_votes')->where('option_id', $oid)->count()]);
        }
        DB::table('polls')->where('id', $pid)->update(['voters_count' => DB::table('poll_votes')->where('poll_id', $pid)->distinct()->count('user_id')]);
        DB::table('posts')->where('id', $post)->update(['has_poll' => true]);
        $this->remember('poll', $oldId, $pid);
    }

    /**
     * An old post's text as HTML. One that can't be converted comes over as plain text, and the import goes on. PHP can also die
     * in the middle (out of memory, out of time), which nothing can catch: so the post at work is noted in a file, and the one
     * that stopped the run twice isn't converted a third time.
     *
     * @param  Closure(): string  $convert
     */
    protected function text(string $kind, int $oldId, ?string $raw, Closure $convert): string
    {
        $key = static::SOURCE.' '.$kind.' '.$oldId;
        $note = self::note();
        if ($this->stopped === null) {
            $was = is_file($note) ? explode("\n", (string) @file_get_contents($note)) : [];
            $this->stopped = [$was[0] ?? '', (int) ($was[1] ?? 0)];
        }
        $times = $this->stopped[0] === $key ? $this->stopped[1] : 0;
        if ($times < 2) {
            @file_put_contents($note, $key."\n".($times + 1));
            try {
                return $this->html($convert());
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->listed('plain', $kind.' '.$oldId);

        return Content::asWritten($raw) ?: '<p></p>';
    }

    private static function note(): string
    {
        return storage_path('framework/cache/forumwright-import-at.txt');
    }

    /** An old post's text, already HTML, with mentions linked to the new handles. */
    protected function html(string $html): string
    {
        return $html === '' ? '<p></p>' : app(Mentions::class)->link($html);
    }

    /** Copies an avatar from an address (errors only skip it: the member keeps their initials). */
    protected function avatarFrom(int $oldUserId, string $url): void
    {
        $uid = $this->target('user', $oldUserId);
        $user = $uid ? User::query()->find($uid) : null;
        if ($user === null || $user->avatar_path || ! preg_match('#^https?://#', $url)) {
            return;
        }
        try {
            $picture = $this->picture($url);
            if ($picture !== null) {
                $tmp = (string) tempnam(sys_get_temp_dir(), 'fwav');
                file_put_contents($tmp, $picture);
                app(Avatars::class)->store($user, new UploadedFile($tmp, basename(parse_url($url, PHP_URL_PATH) ?: 'avatar.png'), null, null, true));
                @unlink($tmp);
            }
        } catch (Throwable) {
        }
    }

    /**
     * A picture's bytes, or null. The old forum's own address is the owner's word, and may well be a server beside this one. Any
     * other address is one the old forum's data names (phpBB's "picture from another site"): that one is asked for only where
     * anybody could ask, never inside this server's own network.
     */
    private function picture(string $url): ?string
    {
        $server = fn (string $address): string => strtolower((string) parse_url($address, PHP_URL_HOST)).':'.(parse_url($address, PHP_URL_PORT) ?? (stripos($address, 'https:') === 0 ? 443 : 80));
        if ($server($url) !== $server((string) ($this->options['avatars_from'] ?? ''))) {
            return app(SafeFetcher::class)->get($url, 'image', 4_000_000)['body'] ?? null;
        }
        $res = Http::timeout(8)->connectTimeout(4)->get($url);

        return $res->successful() && strlen($res->body()) < 4_000_000 ? $res->body() : null;
    }

    /**
     * Old names (lowercase) => new handles, for mentions, from old id => username pairs.
     *
     * @param  array<int|string, mixed>  $names
     * @return array<string, string>
     */
    protected function handleMap(array $names): array
    {
        $pairs = DB::table('import_map')->join('users', 'users.id', '=', 'import_map.target_id')
            ->where('import_map.source', static::SOURCE)->where('import_map.kind', 'user')->pluck('users.handle', 'import_map.source_id');
        $out = [];
        foreach ($names as $id => $name) {
            if (isset($pairs[$id])) {
                $out[mb_strtolower((string) $name)] = (string) $pairs[$id];
            }
        }

        return $out;
    }

    /** @return array<int, string> old user id => new handle */
    protected function handlesById(): array
    {
        return DB::table('import_map')->join('users', 'users.id', '=', 'import_map.target_id')
            ->where('import_map.source', static::SOURCE)->where('import_map.kind', 'user')->pluck('users.handle', 'import_map.source_id')
            ->mapWithKeys(fn ($h, $id) => [(int) $id => (string) $h])->all();
    }
}
