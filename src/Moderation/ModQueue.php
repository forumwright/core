<?php

namespace Forumwright\Moderation;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\Approvals;
use Forumwright\Access\AuditLog;
use Forumwright\Content\RichText;
use Forumwright\Federation\Publisher;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Posting;
use Forumwright\Joining\Answers;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\Group;
use Forumwright\Models\GroupInvite;
use Forumwright\Models\Message;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Report;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Networks\Outsiders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The moderation queue: every open report (grouped by what was reported), every post or reply held for review,
 * and every member waiting for approval, in one place. Each decision is recorded with who, why and a note, in the
 * audit log and on the reports it closes. "Spam" also teaches the spam check (SpamGuard).
 */
final class ModQueue
{
    public const REASONS = ['spam', 'harassment', 'inappropriate', 'off_topic', 'other'];

    public const HELD = 'held';

    /**
     * What deciding on each kind takes. A reported profile is about the person, and what can be done about it (warn,
     * suspend) needs moderate.members, so that's who sees and closes it.
     */
    private const NEEDS = ['post' => 'moderate.posts', 'reply' => 'moderate.posts', 'message' => 'moderate.posts', 'invite' => 'moderate.posts',
        'profile' => 'moderate.members', 'member' => 'moderate.members'];

    public function __construct(
        private readonly AuditLog $log,
        private readonly Approvals $approvals,
        private readonly Messenger $messenger,
        private readonly SpamGuard $spam,
        private readonly Posting $posting,
        private readonly PostAccess $posts,
        private readonly AccessResolver $access,
        private readonly TagAccess $tags,
        private readonly GroupAccess $groups,
    ) {}

    public static function canUse(?User $user): bool
    {
        return self::may($user, 'post') || self::may($user, 'member');
    }

    /** May they see and decide on this kind: post, reply, message, profile or member? */
    public static function may(?User $user, string $type): bool
    {
        return $user !== null && isset(self::NEEDS[$type]) && $user->can(self::NEEDS[$type]);
    }

    /** @return list<string> every kind there is to decide on */
    public static function types(): array
    {
        return array_keys(self::NEEDS);
    }

    /** @return list<string> the kinds of report they may see, as the reports table names them */
    public static function reportTypes(?User $user): array
    {
        return array_values(array_map(self::stored(...), array_filter(self::types(), fn (string $t) => $t !== 'member' && self::may($user, $t))));
    }

    /** Reports about a person (their profile, or a member who is waiting) are stored as "user". */
    private static function stored(string $type): string
    {
        return in_array($type, ['profile', 'member'], true) ? 'user' : $type;
    }

    /**
     * Narrow a list of reports or decisions (with subject_type and subject_id) to what this person may see: their
     * kinds, and nothing from a tag or group whose moderation they're kept out of ("Block here"). For ->tap().
     *
     * @param  list<string>|null  $types  the kinds as that table names them (default: as reports does)
     * @return \Closure(QueryBuilder|Builder<*>): void
     */
    public function seenBy(User $viewer, ?array $types = null): \Closure
    {
        $posts = $this->postsWithin($viewer);

        return function (QueryBuilder|Builder $q) use ($viewer, $types, $posts): void {
            $q->whereIn('subject_type', $types ?? self::reportTypes($viewer));
            $q->where(fn ($q) => $q->where('subject_type', '!=', 'post')->orWhereNotIn('subject_id', self::going()))
                ->where(fn ($q) => $q->where('subject_type', '!=', 'reply')->orWhereNotIn('subject_id', DB::table('replies')->select('id')->whereIn('post_id', self::going())));
            if ($posts !== null) {
                $q->where(fn ($q) => $q->whereNotIn('subject_type', ['post', 'reply'])
                    ->orWhere(fn ($q) => $q->where('subject_type', 'post')->whereIn('subject_id', $posts()))
                    ->orWhere(fn ($q) => $q->where('subject_type', 'reply')->whereIn('subject_id', DB::table('replies')->select('id')->whereIn('post_id', $posts()))));
            }
        };
    }

    /** The posts of groups that are being deleted: gone for everyone, though their rows are there for some minutes. */
    private static function going(): QueryBuilder
    {
        return DB::table('posts')->select('id')->whereIn('group_id', DB::table('groups')->select('id')->whereNotNull('deleting_at'));
    }

    /**
     * The ids of the posts in places this person moderates, or null when they're blocked nowhere. The same answer as
     * PostAccess::canModerate(), for all posts at once.
     *
     * @return (\Closure(): QueryBuilder)|null
     */
    private function postsWithin(User $viewer): ?\Closure
    {
        $tags = $this->tags->all()->reject(fn (Tag $t) => $this->tags->canModerate($viewer, $t))->keys()->all();
        // Someone who moderates the whole site is only kept out of a group by a rule for that group.
        $ids = array_values(array_unique([...$this->access->blockedIn($viewer, 'moderate.posts', 'group'), ...$this->access->blockedIn($viewer, 'forum.view', 'group')])); // or out of the group altogether
        $ruled = $ids === [] ? new Collection : Group::query()->whereIn('id', $ids)->get();
        $this->groups->preload($viewer, $ruled);
        $groups = $ruled->reject(fn (Group $g) => $this->groups->canModerate($viewer, $g))->pluck('id')->all();
        if ($tags === [] && $groups === []) {
            return null;
        }

        return fn () => DB::table('posts')->select('id')->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereNotNull('group_id')->whereNotIn('group_id', $groups))
            ->orWhere(fn ($q) => $q->whereNull('group_id')->whereNotNull('main_tag_id')->whereNotIn('main_tag_id', $tags)));
    }

    /**
     * Posts and replies held for review that this person may decide.
     *
     * @return array{post: Builder<Post>, reply: Builder<Reply>}|null null: they don't moderate posts
     */
    private function waiting(User $viewer): ?array
    {
        if (! self::may($viewer, 'post')) {
            return null;
        }
        $posts = $this->postsWithin($viewer);

        return [
            'post' => Post::query()->where('hidden_reason', self::HELD)->whereNotIn('id', self::going())->when($posts !== null, fn (Builder $q) => $q->whereIn('id', $posts())),
            'reply' => Reply::query()->where('hidden_reason', self::HELD)->whereNotIn('post_id', self::going())->when($posts !== null, fn (Builder $q) => $q->whereIn('post_id', $posts())),
        ];
    }

    /**
     * Replies in this discussion that nobody has approved yet, and the number of the newest reply: one query for both,
     * the discussion's page needs them together.
     *
     * @return array{last: int, waits: array{n: int, first: int, via: string|null}|null} via: when all of them came from one network
     */
    public static function inThread(Post $post): array
    {
        $g = DB::connection()->getQueryGrammar();
        [$id, $why, $via] = [$g->wrap('id'), $g->wrap('hidden_reason'), $g->wrap('via')];
        $held = "case when {$why} = '".self::HELD."' then";
        $r = DB::table('replies')->where('post_id', $post->id)
            ->selectRaw("max({$id}) as last, count({$held} 1 end) as n, min({$held} {$id} end) as first, count({$held} {$via} end) as outside, min({$held} {$via} end) as one, max({$held} {$via} end) as other")->first();
        $n = (int) ($r->n ?? 0);

        return ['last' => (int) ($r->last ?? 0), 'waits' => $n === 0 ? null : ['n' => $n, 'first' => (int) $r->first, 'via' => (int) $r->outside === $n && $r->one === $r->other ? $r->one : null]];
    }

    /**
     * What any change of what waits shows in, wherever it is: for the one question of a live check, which signs it and tells nobody.
     *
     * @return array<string, QueryBuilder>
     */
    public static function signs(): array
    {
        $out = [];
        foreach ([
            'reports' => fn () => DB::table('reports')->where('status', 'open'),
            'held_posts' => fn () => DB::table('posts')->where('hidden_reason', self::HELD),
            'held_replies' => fn () => DB::table('replies')->where('hidden_reason', self::HELD),
            'asking' => fn () => User::query()->waiting()->toBase(),
        ] as $name => $rows) {
            $out[$name] = $rows()->selectRaw('count(*)');
            $out[$name.'_which'] = $rows()->selectRaw('sum(id)');
        }

        return $out;
    }

    /** How many things wait that this person may decide. */
    public function count(User $viewer): int
    {
        $held = $this->waiting($viewer);
        $reported = fn (string $type) => DB::table('reports')->select('subject_id')->where('status', 'open')->where('subject_type', $type); // one that waits and is reported is one thing

        $all = [DB::query()->fromSub(DB::table('reports')->where('status', 'open')->tap($this->seenBy($viewer))->select('subject_type', 'subject_id')->distinct(), 'open_reports')];
        if ($held !== null) {
            array_push($all, $held['post']->whereNotIn('id', $reported('post')), $held['reply']->whereNotIn('id', $reported('reply')));
        }
        if (self::may($viewer, 'member')) {
            $all[] = User::query()->waiting();
        }
        $one = DB::query(); // it's on every page they open, and in every live check
        foreach ($all as $i => $part) {
            $one->selectSub($part->selectRaw('count(*)'), 'n'.$i);
        }

        return (int) array_sum((array) $one->first());
    }

    /** @return list<array<string, mixed>> what needs a look by this person, oldest first */
    public function items(User $viewer): array
    {
        $reports = DB::table('reports')->where('status', 'open')->tap($this->seenBy($viewer))->orderBy('id')->limit(500)->get();
        $groups = $reports->groupBy(fn ($r) => ($r->subject_type === 'user' ? 'profile' : $r->subject_type).':'.$r->subject_id);
        $held = array_map(fn (Builder $q) => $q->orderBy('hidden_at')->limit(100)->pluck('id')->all(), $this->waiting($viewer) ?? []) + ['post' => [], 'reply' => []];
        $ids = ['post' => [], 'reply' => [], 'message' => [], 'invite' => [], 'profile' => []];
        foreach ($groups->keys() as $key) {
            [$t, $id] = explode(':', $key);
            $ids[$t][] = (int) $id;
        }
        $ids['post'] = array_merge($ids['post'], $held['post']);
        $ids['reply'] = array_merge($ids['reply'], $held['reply']);
        $subjects = [
            'post' => Post::query()->whereIn('id', $ids['post'])->with(['author:id,handle,display_name,avatar_path,trust_level,created_at', 'group:id,slug'])->get()->keyBy('id'),
            'reply' => Reply::query()->whereIn('id', $ids['reply'])->with(['author:id,handle,display_name,avatar_path,trust_level,created_at', 'post:id,title,group_id', 'post.group:id,slug'])->get()->keyBy('id'),
            'message' => Message::query()->whereIn('id', $ids['message'])->with('author:id,handle,display_name,avatar_path,trust_level,created_at')->get()->keyBy('id'),
            'invite' => GroupInvite::query()->whereIn('id', $ids['invite'])->whereNotNull('note')->with(['by:id,handle,display_name,avatar_path,trust_level,created_at', 'group:id,slug,name'])->get()->keyBy('id'),
            'profile' => User::query()->whereIn('id', $ids['profile'])->get()->keyBy('id'),
        ];
        // What somebody wrote in an invitation is theirs to judge; which group it was for only if it's there for them.
        $subjects['invite']->each(fn (GroupInvite $i) => $i->group === null || $this->groups->mayRead($viewer, $i->group) ? null : $i->setRelation('group', null));
        $reporters = User::query()->whereIn('id', $reports->pluck('reporter_id')->filter()->unique()->all())->get(['id', 'handle', 'display_name'])->keyBy('id');

        $items = [];
        foreach ($groups as $key => $rows) {
            [$t, $id] = explode(':', $key);
            $subject = $subjects[$t][(int) $id] ?? null;
            $items[] = $this->item($t, (int) $id, $subject, 'report', [
                'count' => $rows->count(),
                'reasons' => $rows->countBy('reason')->sortDesc()->all(),
                'notes' => $rows->pluck('note')->filter()->take(3)->values()->all(),
                'reporters' => $rows->pluck('reporter_id')->unique()->map(fn ($r) => $reporters[$r]->display_name ?? null)->filter()->take(3)->values()->all(),
                'since' => $rows->min('created_at'),
            ]);
        }
        foreach (['post', 'reply'] as $t) {
            foreach ($held[$t] as $id) {
                if (! $groups->has($t.':'.$id)) {
                    $subject = $subjects[$t][$id] ?? null;
                    $items[] = $this->item($t, $id, $subject, 'held', ['since' => $subject?->hidden_at]);
                }
            }
        }
        $waiting = self::may($viewer, 'member') ? User::query()->waiting()->orderBy('awaiting_approval_at')->limit(100)->get() : new Collection;
        $answers = $waiting->isEmpty() ? [] : app(Answers::class)->read($viewer, $waiting->pluck('id')->all());
        foreach ($waiting as $u) {
            $items[] = ['kind' => 'member', 'type' => 'member', 'id' => $u->id, 'gone' => false, 'since' => $u->awaiting_approval_at,
                'title' => $u->display_name, 'excerpt' => $u->bio, 'url' => route('forumwright.profile', $u->handle), 'author' => $u, 'answers' => $answers[$u->id]['answers'] ?? [], 'spared' => $answers[$u->id]['spared'] ?? null];
        }
        usort($items, fn ($a, $b) => strcmp((string) $a['since'], (string) $b['since']));

        return $items;
    }

    /** @return Collection<int, \stdClass> decisions on what this person may decide, newest first */
    public function history(User $viewer, int $limit = 50): Collection
    {
        $rows = DB::table('audit_log')->where('action', 'like', 'mod.%')
            ->tap($this->seenBy($viewer, array_keys(array_filter(self::NEEDS, fn (string $p) => $viewer->can($p)))))->orderByDesc('id')->limit($limit)->get();
        $actors = User::query()->whereIn('id', $rows->pluck('actor_id')->filter()->unique()->all())->get(['id', 'display_name', 'handle'])->keyBy('id');

        return $rows->map(function ($r) use ($actors) {
            $r->actor = $actors[$r->actor_id] ?? null;
            $r->details = json_decode((string) $r->details, true) ?: [];

            return $r;
        });
    }

    /**
     * Keep it, remove it, or remove it as spam (which also teaches the spam check); let a waiting member in, or turn them away.
     * Keeping something and a yes have no reason (""): why it was reported is in the report. Turning somebody away needs none.
     */
    public function decide(User $mod, string $type, int $id, string $action, string $reason, ?string $note): void
    {
        if (! self::may($mod, $type)) {
            throw new AuthorizationException;
        }
        if ($action === 'keep') {
            $reason = '';
        }
        if (! in_array($reason, $type === 'member' || $action === 'keep' ? ['', ...self::REASONS] : self::REASONS, true) || ! in_array($action, ['keep', 'remove', 'spam'], true)) {
            throw ValidationException::withMessages(['reason' => __('forumwright::moderation.pick_reason')]);
        }
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null;

        DB::transaction(function () use ($mod, $type, $id, $action, $reason, $note) {
            // A message or an invitation comes to a moderator by a report only. Without one that's still open (never sent, or
            // decided a moment ago by somebody else) there's nothing to decide: like a number that was never used.
            if (in_array($type, ['message', 'invite'], true)
                && DB::table('reports')->where('status', 'open')->where('subject_type', self::stored($type))->where('subject_id', $id)->lockForUpdate()->value('id') === null) {
                throw (new ModelNotFoundException)->setModel(Report::class, [$id]);
            }
            match ($type) {
                'post', 'reply' => $this->decidePost($mod, $type, $id, $action, $reason),
                'message' => $action === 'keep' ? null : $this->messenger->moderatorDelete($mod, Message::query()->findOrFail($id), __('forumwright::moderation.reason_'.$reason).($note ? ': '.$note : '')),
                'invite' => $action === 'keep' ? null : GroupInvite::query()->whereKey($id)->whereNotNull('user_id')->update(['note' => null, 'ends_at' => now()]),
                'member' => $this->decideMember($mod, $id, $action, $note),
                'profile' => null,
                default => throw ValidationException::withMessages(['type' => 'Unknown item.']),
            };
            DB::table('reports')->where('status', 'open')->where('subject_type', self::stored($type))->where('subject_id', $id)
                ->update(['status' => 'resolved', 'resolved_by' => $mod->id, 'resolution' => mb_substr($action.($reason === '' ? '' : ': '.$reason).($note ? ' - '.$note : ''), 0, 255), 'updated_at' => now()]);
            $this->log->record($mod, 'mod.'.$action, $type, $id, array_filter(['reason' => $reason, 'note' => $note]));
        });
    }

    private function decidePost(User $mod, string $type, int $id, string $action, string $reason): void
    {
        $subject = $type === 'post' ? Post::query()->findOrFail($id) : Reply::query()->findOrFail($id);
        // Site moderators can be kept out of one tag or group ("Block here").
        if (! $this->posts->canModerate($mod, $subject instanceof Post ? $subject : $subject->post()->firstOrFail())) {
            throw new AuthorizationException;
        }
        if ($action === 'keep') {
            $this->posting->release($subject, queue: true);

            return;
        }
        $subject->forceFill(['hidden_at' => $subject->hidden_at ?? now(), 'hidden_reason' => 'removed: '.$reason])->save();
        app(Publisher::class)->removed($subject, (int) $subject->user_id);
        if ($action === 'spam') {
            $this->spam->learn($mod, $subject);
        }
        if ($subject->via !== null && ($action === 'spam' || $reason === 'spam')) {
            Outsiders::doubt((int) $subject->user_id);
        }
    }

    private function decideMember(User $mod, int $id, string $action, ?string $note): void
    {
        // Only someone who is waiting, and never anyone at or above the moderator's own place in the role list.
        $member = User::query()->waiting()->findOrFail($id);
        if (! $this->access->outranks($mod, $member)) {
            throw new AuthorizationException;
        }
        if ($action === 'keep') {
            $this->approvals->approve($mod, $member, $note);
        } else {
            $member->forceFill(['suspended_at' => now()])->save();
        }
    }

    /**
     * @param  Post|Reply|Message|GroupInvite|User|null  $subject
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function item(string $type, int $id, mixed $subject, string $kind, array $extra): array
    {
        $author = $subject instanceof User ? $subject : ($subject instanceof GroupInvite ? $subject->by : $subject?->author);
        [$title, $excerpt, $url] = match (true) {
            $subject instanceof Post => [$subject->title, RichText::plain($subject->body), $subject->url()],
            $subject instanceof Reply => [$subject->post?->title, RichText::plain($subject->body), $subject->post ? $subject->post->url().'#r'.$subject->id : null],
            $subject instanceof Message => [null, $subject->body, null],
            $subject instanceof GroupInvite => [$subject->group?->name, $subject->note, $subject->group?->url()],
            $subject instanceof User => [$subject->display_name, $subject->bio, route('forumwright.profile', $subject->handle)],
            default => [null, null, null],
        };

        return $extra + ['kind' => $kind, 'type' => $type, 'id' => $id, 'subject' => $subject, 'author' => $author, 'title' => $title,
            'excerpt' => $excerpt !== null ? mb_substr((string) $excerpt, 0, 400) : null, 'url' => $url, 'gone' => $subject === null];
    }
}
