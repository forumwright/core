<?php

namespace Forumwright\Audit;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Access\PermissionRegistry;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Resources\Members\MembersResource;
use Forumwright\Courses\Courses;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Knowledge\Articles;
use Forumwright\Models\Course;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\KbArticle;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The log as one person may read it: what staff did, as sentences, newest first. A line about a place shows only to
 * someone who can open that place now; when that can't be told anymore, only to the owner. Names and titles are
 * looked up when it's read, so someone who left, and a title its author deleted, don't come back through it.
 *
 * @phpstan-type Line array{id: int, area: string, at: Carbon, say: list<string|array{string, string|null}>, more: string|null, bad: bool}
 */
final class Trail
{
    private const BATCH = 60;

    /** How many it looks through for one page, for someone who may see few of them. "Show older" goes on from there. */
    private const LOOK = 600;

    /** What each area takes, beside opening the page. Money is the owner's alone, like the payments pages. */
    private const NEEDS = ['members' => 'moderate.members', 'roles' => 'roles.manage', 'posts' => 'moderate.posts'];

    private User $viewer;

    private bool $owner = false;

    /** @var array<string, Collection<int, covariant object>> what the lines at hand point at, by kind, keyed by id */
    private array $found = [];

    public function __construct(
        private readonly AccessResolver $access,
        private readonly PermissionRegistry $permissions,
        private readonly PostAccess $posts,
        private readonly TagAccess $tags,
        private readonly GroupAccess $groups,
        private readonly Courses $courses,
        private readonly Articles $articles,
    ) {}

    /**
     * @param  array{area?: string|null, by?: int|null, about?: int|null, until?: Carbon|null}  $only  until: up to, not including
     * @return array{lines: list<Line>, older: int|null} older: go on below this number
     */
    public function page(User $viewer, array $only = [], ?int $before = null, int $size = 30): array
    {
        $this->for($viewer);
        $query = $this->told()->when(($only['area'] ?? null) !== null, fn (Builder $q) => $q->where('area', $only['area']))
            ->when(($only['by'] ?? null) !== null, fn (Builder $q) => $q->where('actor_id', $only['by']))
            ->when(($only['about'] ?? null) !== null, fn (Builder $q) => $q->where('about_id', $only['about']));
        if (($until = $only['until'] ?? null) !== null) {
            $top = $this->lastBefore($until);
            $query->where('id', '<=', $top)->where('created_at', '<', $until);
        }
        $lines = [];
        for ($looked = 0; $looked < self::LOOK; $looked += self::BATCH) {
            $rows = (clone $query)->when($before !== null, fn (Builder $q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(self::BATCH)->get();
            foreach ($this->read($rows) as $line) {
                if (count($lines) === $size) {
                    return ['lines' => $lines, 'older' => $lines[$size - 1]['id']];
                }
                $lines[] = $line;
            }
            if ($rows->count() < self::BATCH) {
                return ['lines' => $lines, 'older' => null];
            }
            $before = (int) $rows->last()->id;
        }

        return ['lines' => $lines, 'older' => $before];
    }

    /**
     * These rows of the log, without the ones this person may not see.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @return list<Line>
     */
    public function lines(User $viewer, Collection $rows): array
    {
        $this->for($viewer);

        return $this->read($rows);
    }

    /**
     * How much was done in the last seven days, and by how many. Only for someone who sees every line: for anyone else it
     * would count what they aren't shown. Stops at Hero::EXACT lines, however busy the week.
     *
     * @return array{lines: int, people: int}|null
     */
    public function week(User $viewer): ?array
    {
        $this->for($viewer);
        if (! $this->owner) {
            return null;
        }
        $lines = $this->told()->where('created_at', '>=', now()->subDays(7))->select('actor_id')->limit(Hero::EXACT);
        $n = DB::query()->fromSub($lines, 'week_lines')->selectRaw('count(*) as n, count(distinct actor_id) as people')->first();

        return ['lines' => (int) $n?->n, 'people' => (int) $n?->people];
    }

    /** Every line but Moderation's own of a yes to a new member: the log has that already, as member.approve. The Decided tab reads it. */
    private function told(): Builder
    {
        return DB::table('audit_log')->where(fn (Builder $q) => $q->where('action', '!=', 'mod.keep')->orWhere('subject_type', '!=', 'member'));
    }

    /** Whether this person sees every line. */
    public function isOwner(User $viewer): bool
    {
        $this->for($viewer);

        return $this->owner;
    }

    private function for(User $viewer): void
    {
        $this->viewer = $viewer;
        $this->owner = $this->access->rolesFor($viewer)->contains(fn (Role $r) => $r->grants_all);
    }

    /**
     * The highest number of a line from before this moment. Lines saved at the same time may be numbered out of order, so
     * it looks at the last few minutes and not only at the last line.
     */
    private function lastBefore(Carbon $until): int
    {
        $last = DB::table('audit_log')->where('created_at', '<', $until)->max('created_at');

        return $last === null ? 0 : (int) DB::table('audit_log')->where('created_at', '<', $until)->where('created_at', '>=', Carbon::parse($last)->subMinutes(10))->max('id');
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return list<Line>
     */
    private function read(Collection $rows): array
    {
        $rows = $rows->map(function (\stdClass $r): \stdClass {
            $d = json_decode((string) $r->details, true);
            $r->d = is_array($d) ? $d : [];
            $r->old = $r->area === null; // OldLines hasn't come to it yet: only the owner sees it
            $r->area ??= AuditLog::area((string) $r->action);
            $r->about_id ??= in_array($r->subject_type, ['user', 'member', 'profile'], true) ? $r->subject_id : null;

            return $r;
        })->filter(fn (\stdClass $r) => $this->mayArea($r) && ! ($r->action === 'mod.keep' && $r->subject_type === 'member')); // as told()
        $this->find($rows);
        $out = [];
        foreach ($rows as $r) {
            if ($this->owner || $this->mayPlace($r)) {
                $out[] = ['id' => (int) $r->id, 'area' => (string) $r->area, 'at' => Carbon::parse($r->created_at), 'say' => $this->say($r), 'more' => Sentences::more((string) $r->action, $r->d), 'bad' => in_array($r->action, ['member.suspend', 'member.delete'], true)];
            }
        }

        return $out;
    }

    /**
     * Everything these lines point at, in a fixed number of queries.
     *
     * @param  Collection<int, \stdClass>  $rows
     */
    private function find(Collection $rows): void
    {
        $ids = fn (string $type) => $rows->where('subject_type', $type)->pluck('subject_id');
        $reports = DB::table('reports')->whereIn('id', $ids('report')->all())->get(['id', 'subject_type', 'subject_id'])->keyBy('id');
        $replies = Reply::query()->whereIn('id', $ids('reply')->merge($rows->map(fn ($r) => $r->subject_type === 'post' ? $r->d['reply'] ?? null : null))->merge($reports->where('subject_type', 'reply')->pluck('subject_id'))->filter()->unique()->all())->get(['id', 'post_id', 'user_id'])->keyBy('id');
        $posts = Post::query()->whereIn('id', $ids('post')->merge($replies->pluck('post_id'))->merge($reports->where('subject_type', 'post')->pluck('subject_id'))->filter()->unique()->all())->with(['group', 'tags'])->get()->keyBy('id');
        $scoped = fn (string $scope) => $rows->map(fn ($r) => ($r->d['scope'] ?? null) === $scope ? $r->d['scope_id'] ?? null : null);
        $courses = Course::query()->whereIn('id', $ids('course')->merge($scoped('course'))->filter()->unique()->all())->with('group')->get()->keyBy('id');
        $groups = Group::query()->whereIn('id', $ids('group')->merge($scoped('group'))->merge($rows->map(fn ($r) => $r->d['group'] ?? null))->filter()->unique()->all())->get()->keyBy('id');
        $articles = $ids('kb_article')->isEmpty() ? new Collection : KbArticle::query()->whereIn('id', $ids('kb_article')->unique()->all())->get(['id', 'section_id', 'title'])->keyBy('id');
        $people = User::query()->whereIn('id', $rows->pluck('actor_id')->merge($rows->pluck('about_id'))->merge($rows->map(fn ($r) => is_int($r->d['with'] ?? null) ? $r->d['with'] : null))->filter()->unique()->all())
            ->get(['id', 'handle', 'display_name', 'anonymized_at'])->keyBy('id');
        $this->groups->preload($this->viewer, (new \Illuminate\Database\Eloquent\Collection($groups->values()->all()))->merge($posts->pluck('group')->filter())->merge($courses->pluck('group')->filter())->unique('id')->values());
        $this->found = ['report' => $reports, 'reply' => $replies, 'post' => $posts, 'course' => $courses, 'group' => $groups, 'kb_article' => $articles, 'user' => $people];
    }

    private function mayArea(\stdClass $r): bool
    {
        if ($r->area === 'money' && ! $this->owner) {
            return false;
        }
        $needs = match (true) {
            $r->subject_type === 'page' => 'pages.manage',
            in_array($r->subject_type, ['user', 'member', 'profile'], true) => 'moderate.members',
            default => self::NEEDS[$r->area] ?? null,
        };

        return $needs === null || $this->access->can($this->viewer, $needs);
    }

    /** Whether they can open every place this line is about or names. */
    private function mayPlace(\stdClass $r): bool
    {
        if ($r->old || ! $this->may((string) $r->subject_type, $r->subject_id === null ? null : (int) $r->subject_id, $r->d)) {
            return false;
        }
        $named = match ($r->action) {
            'role.permission' => ($r->d['scope'] ?? '') === '' ? [] : [[(string) $r->d['scope'], $r->d['scope_id'] ?? null]],
            'discussion.move' => [...(($r->d['from'] ?? null) === null ? [] : [['tag', $r->d['from']]]), ['tag', $r->d['to'] ?? null]],
            'course.included_with_group' => [['group', $r->d['group'] ?? null]],
            'tag.delete' => isset($r->d['to']) ? [['tag', $r->d['to']]] : [],
            default => [],
        };
        foreach ($named as [$type, $id]) {
            if (! $this->may($type, is_numeric($id) ? (int) $id : null, [])) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, mixed> $d */
    private function may(string $type, ?int $id, array $d): bool
    {
        switch ($type) {
            case 'post':
                $post = $this->found['post']->get($id);

                return $post instanceof Post ? $this->posts->canModerate($this->viewer, $post) && $this->posts->canView($this->viewer, $post)
                    : (isset($d['tag']) ? $this->may('tag', (int) $d['tag'], []) : isset($d['group']) && $this->may('group', (int) $d['group'], []));
            case 'reply':
                $reply = $this->found['reply']->get($id);

                return $reply instanceof Reply && $this->may('post', $reply->post_id, []);
            case 'report':
                $report = $this->found['report']->get($id);

                return $report !== null && match ($report->subject_type) {
                    'user' => $this->access->can($this->viewer, 'moderate.members'),
                    'message', 'invite' => true,
                    default => $this->may((string) $report->subject_type, (int) $report->subject_id, []),
                };
            case 'tag':
                $tag = $this->tags->all()->get($id);

                return $tag !== null && $this->tags->canView($this->viewer, $tag);
            case 'group':
                $group = $this->found['group']->get($id);

                return $group instanceof Group && $this->groups->canView($this->viewer, $group);
            case 'course':
                $course = $this->found['course']->get($id);

                return $course instanceof Course && $this->courses->canSee($this->viewer, $course);
            case 'kb_article':
                $article = $this->found['kb_article']->get($id);

                return $article instanceof KbArticle && $this->may('kb_section', $article->section_id, []);
            case 'kb_section':
                $section = $this->articles->sections()->get($id);

                return $section !== null && $this->articles->canOpen($this->viewer, $section);
            case '': case 'user': case 'member': case 'profile': case 'message': case 'invite': case 'role':
                return true;
            default:
                return true; // an extension's own: its line has nothing in it but the name of what was done
        }
    }

    /** @return list<string|array{string, string|null}> plain words, and names with an address or null */
    private function say(\stdClass $r): array
    {
        $out = [];
        foreach (preg_split('/(\{[^}]+\})/', Sentences::of((string) $r->action, $r->subject_type, $r->d), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            array_push($out, ...($part[0] === '{' ? $this->name(substr($part, 1, -1), $r) : [$part]));
        }

        return $out;
    }

    /** @return list<string|array{string, string|null}> */
    private function name(string $what, \stdClass $r): array
    {
        $detail = fn (string $key): string => is_scalar($r->d[$key] ?? null) ? (string) $r->d[$key] : '';

        return match (true) {
            $what[0] === '=' => [[$detail(substr($what, 1)) === '' ? '?' : $detail(substr($what, 1)), null]],
            $what[0] === '#' => [number_format((int) $detail(substr($what, 1)))],
            $what === 'by' => [$r->actor_id !== null ? $this->person((int) $r->actor_id) : (in_array($r->d['via'] ?? null, ['console', 'file'], true) ? 'Someone on the server' : 'The site')],
            $what === 'about' => [$this->person($r->about_id === null ? null : (int) $r->about_id)],
            $what === 'with' => [$this->person(is_int($r->d['with'] ?? null) ? $r->d['with'] : null)],
            $what === 'thing' => $this->thing($r),
            $what === 'place' => [$this->place((string) $r->subject_type, (int) $r->subject_id, gone: 'that’s gone now')],
            $what === 'togroup' => [$this->place('group', (int) $detail('group'), gone: 'that’s gone now')],
            $what === 'extensions' => match (count($all = Sentences::extensions($r->d))) {
                0 => ['the extensions'], 1 => ['the extension ', [$all[0]['name'], null]], default => [count($all).' extensions']
            },
            $what === 'role' => [[$this->access->roles()->firstWhere('id', (int) $r->subject_id)->name ?? 'a deleted role', null]],
            $what === 'permission' => [$this->permissions->has($detail('permission')) ? $this->permissions->get($detail('permission'))['label'] : Sentences::unknown($detail('permission'))],
            $what === 'in' => $detail('scope') === '' ? [] : [' in ', $this->place($detail('scope'), (int) $detail('scope_id'))],
            $what === 'from', $what === 'to' => $detail($what) === '' ? ['no tag'] : [$this->place('tag', (int) $detail($what), $detail($what.'_name'))],
            $what === 'direction' => [$detail('direction') === 'up' ? 'up' : 'down'],
            $what === 'grouprole' => [match ($detail('role')) {
                GroupMember::OWNER => 'the owner', GroupMember::MODERATOR => 'a moderator', default => 'a member'
            }],
            $what === 'unknown' => [[Sentences::unknown((string) $r->action), null]],
            default => [],
        };
    }

    /** @return string|array{string, string|null} */
    private function person(?int $id): string|array
    {
        $user = $id === null ? null : $this->found['user']->get($id);
        if (! $user instanceof User) {
            return 'someone';
        }

        return $user->anonymized_at !== null ? [__('forumwright::members.deleted_member'), null]
            : [$user->display_name, $this->access->can($this->viewer, 'moderate.members') ? MembersResource::getUrl('view', ['record' => $user]) : route('forumwright.profile', $user->handle)];
    }

    /** @return string|array{string, string|null} */
    private function place(string $type, int $id, string $was = '', string $gone = 'one that’s gone'): string|array
    {
        $at = match ($type) {
            'tag' => $this->tags->all()->get($id),
            'kb_section' => $this->articles->sections()->get($id),
            default => ($this->found[$type] ?? null)?->get($id),
        };

        return $at === null ? ($was === '' ? $gone : [$was, null]) : [(string) ($at->name ?? $at->title), $at->url()];
    }

    /**
     * "a reply by Jonas in Which lens?", as far as it's still known.
     *
     * @return list<string|array{string, string|null}>
     */
    private function thing(\stdClass $r): array
    {
        [$type, $id] = [$r->subject_type, (int) $r->subject_id];
        if ($type === 'report' && ($report = $this->found['report']->get($id)) !== null) {
            [$type, $id] = [$report->subject_type, (int) $report->subject_id];
        }
        $by = $r->about_id === null ? [] : [' by ', $this->person((int) $r->about_id)];
        $from = $r->about_id === null ? [] : [' from ', $this->person((int) $r->about_id)];
        if ($type === 'user') {
            return ['the profile of ', $this->person($r->about_id === null ? null : (int) $r->about_id)];
        }
        if ($type === 'message') {
            return ['a private message', ...$from];
        }
        if ($type === 'invite') {
            return ['the words in an invitation', ...$from];
        }
        $isReply = $type === 'reply' || ($type === 'post' && isset($r->d['reply']));
        $post = $this->found['post']->get($type === 'reply' ? $this->found['reply']->get($id)?->post_id : $id);
        $place = match (true) {
            ! $post instanceof Post => isset($r->d['tag']) ? [' in ', $this->place('tag', (int) $r->d['tag'])] : (isset($r->d['group']) ? [' in ', $this->place('group', (int) $r->d['group'])] : []),
            ! $post->isDiscussion() => $post->group === null ? [] : [' in ', [$post->group->name, $post->group->url()]],
            $post->hidden_reason === Post::BY_AUTHOR || in_array((string) $post->getRawOriginal('title'), ['', Post::DELETED], true) => $isReply ? [' in a deleted discussion'] : [],
            default => null,
        };
        if ($place === null) { // a discussion that has its title
            $title = [(string) $post->title, $post->url()];

            return $isReply ? ['a reply', ...$by, ' in ', $title] : ['the discussion ', $title, ...$by];
        }

        return [$isReply ? 'a reply' : ($post instanceof Post && $post->isDiscussion() || isset($r->d['tag']) ? 'a discussion' : 'a post'), ...$by, ...$place];
    }
}
