<?php

namespace Forumwright\Import;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * XenForo 2 (table prefix usually xf_): members (XenForo 2's bcrypt as is, XenForo 1's salted SHA checked at first
 * sign-in), admins and moderators, categories and forums as nested tags, threads, posts, positive reactions as
 * upvotes, solutions in question threads, polls and avatars. Moderated and deleted content stays behind.
 */
final class XenforoImporter extends ForumImporter
{
    public const SOURCE = 'xenforo';

    /** The set of permissions XenForo uses for everyone who isn't signed in. */
    private const GUESTS = 1;

    /** @var array<string, string>|null */
    private ?array $handles = null;

    /** @var array<int, string>|null */
    private ?array $byId = null;

    public function survey(): array
    {
        return [
            'members' => $this->has('user') ? $this->t('user')->count() : 0,
            'forums' => $this->has('node') ? $this->t('node')->whereIn('node_type_id', ['Forum', 'Category'])->count() : 0,
            'discussions' => $this->has('thread') ? $this->t('thread')->where('discussion_state', 'visible')->count() : 0,
            'posts' => $this->has('post') ? $this->t('post')->where('message_state', 'visible')->count() : 0,
            'likes' => $this->has('reaction_content') ? $this->t('reaction_content')->where('content_type', 'post')->where('is_counted', 1)->count() : 0,
            'polls' => $this->has('poll') ? $this->t('poll')->where('content_type', 'thread')->count() : 0,
        ];
    }

    protected function areas(): array
    {
        return $this->has('node') ? $this->t('node')->get(['node_id', 'title', 'node_type_id', 'parent_node_id'])
            ->mapWithKeys(fn ($n) => [(int) $n->node_id => ['name' => in_array($n->node_type_id, ['Forum', 'Category'], true) ? (string) $n->title : null, 'parent' => (int) $n->parent_node_id ?: null]])->all() : [];
    }

    /**
     * XenForo keeps what it worked out for guests (permission combination 1), private nodes and inherited rules included: so
     * that's read, instead of working it out again. A forum is open when guests see it, other people's threads and their text.
     */
    protected function openAreas(): array
    {
        if (! $this->has('node') || ! $this->has('permission_combination') || ! $this->has('permission_cache_content')) {
            return [];
        }
        if ($this->guestsMayLook() !== true) {
            return [];
        }
        $nodes = $this->t('permission_cache_content')->where('permission_combination_id', self::GUESTS)->where('content_type', 'node')->pluck('cache_value', 'content_id');

        return $this->t('node')->get(['node_id', 'node_type_id'])->filter(function ($n) use ($nodes): bool {
            $may = self::stored($nodes[$n->node_id] ?? null);

            return ($may['view'] ?? null) === true && ($n->node_type_id !== 'Forum' || (($may['viewOthers'] ?? null) === true && ($may['viewContent'] ?? null) === true));
        })->map(fn ($n) => (int) $n->node_id)->values()->all();
    }

    protected function discussionsIn(int $area): iterable
    {
        return $area !== 0 ? $this->t('thread')->where('node_id', $area)->pluck('thread_id') : [];
    }

    /** @return array<string, mixed> what XenForo stored: JSON, or PHP's own format from before 2.2 */
    private static function stored(mixed $stored): array
    {
        $read = json_decode((string) $stored, true);

        return is_array($read) ? $read : (is_array($read = @unserialize((string) $stored, ['allowed_classes' => false])) ? $read : []);
    }

    protected function users(): int
    {
        $rows = $this->t('user')->where('user_id', '>', $this->last('user'))->orderBy('user_id')->limit(self::CHUNK)->get();
        $auth = $this->has('user_authenticate') ? $this->t('user_authenticate')->whereIn('user_id', $rows->pluck('user_id')->all())->get()->keyBy('user_id') : collect();
        foreach ($rows as $u) {
            $a = $auth->get($u->user_id);
            $data = $a ? @unserialize((string) $a->data, ['allowed_classes' => false]) : null;
            $hash = is_array($data) ? (string) ($data['hash'] ?? '') : '';
            $legacy = null;
            if ($hash !== '' && ! str_starts_with($hash, '$2') && isset($data['salt'])) {
                $legacy = ['algo' => 'xf_core', 'hash' => $hash, 'salt' => (string) $data['salt'], 'func' => (string) ($data['hashFunc'] ?? 'sha256')];
            }
            $this->member((int) $u->user_id, [
                'username' => (string) $u->username, 'email' => (string) $u->email, 'verified' => in_array($u->user_state, ['valid'], true),
                'password' => str_starts_with($hash, '$2') ? $hash : null, 'legacy' => $legacy,
                'created_at' => Carbon::createFromTimestamp((int) $u->register_date),
                'last_seen_at' => $u->last_activity ? Carbon::createFromTimestamp((int) $u->last_activity) : null,
                'suspended' => ! empty($u->is_banned) ? 'Banned on the old forum' : null,
            ]);
        }

        return $rows->count();
    }

    public function privateAsAWhole(): bool
    {
        return $this->has('permission_combination') && $this->guestsMayLook() === false;
    }

    private function guestsMayLook(): ?bool
    {
        $may = self::stored($this->t('permission_combination')->where('permission_combination_id', self::GUESTS)->value('cache_value'))['general']['view'] ?? null;

        return is_bool($may) ? $may : null;
    }

    /** Only those who were it for the whole board: XenForo also calls someone a moderator who looks after one forum, or an admin who may do a few things. */
    protected function staff(): int
    {
        $n = 0;
        foreach (['admin' => 'is_super_admin', 'moderator' => 'is_super_moderator'] as $role => $everywhere) {
            foreach ($this->column($role, $everywhere) ? $this->t($role)->where($everywhere, 1)->pluck('user_id') : [] as $id) {
                $n += $this->role((int) $id, $role);
            }
        }

        return $n;
    }

    protected function partStaff(): array
    {
        $out = [];
        foreach ($this->t('user')->where(fn ($q) => $q->where('is_admin', 1)->orWhere('is_moderator', 1))->get(['user_id', 'is_admin']) as $u) {
            $out[(int) $u->user_id] = ['admin' => (bool) $u->is_admin, 'areas' => []];
        }
        foreach ($this->has('moderator_content') ? $this->t('moderator_content')->where('content_type', 'node')->get(['user_id', 'content_id']) : [] as $m) {
            $out[(int) $m->user_id] ??= ['admin' => false, 'areas' => []];
            $out[(int) $m->user_id]['areas'][] = (int) $m->content_id;
        }

        return $out;
    }

    protected function tags(): int
    {
        foreach ($this->t('node')->whereIn('node_type_id', ['Forum', 'Category'])->orderBy('lft')->get() as $n) {
            $this->tag((int) $n->node_id, (string) $n->title, (int) $n->parent_node_id ?: null, null, (string) ($n->description ?? ''), (int) $n->display_order);
        }

        return 0;
    }

    protected function discussions(): int
    {
        $rows = $this->t('thread')->where('discussion_state', 'visible')->where('thread_id', '>', $this->last('discussion'))->orderBy('thread_id')->limit(self::CHUNK)->get();
        $first = $this->t('post')->whereIn('post_id', $rows->pluck('first_post_id')->all())->get()->keyBy('post_id');
        foreach ($rows as $t) {
            $p = $first->get($t->first_post_id);
            $this->discussion((int) $t->thread_id, [
                'title' => (string) $t->title, 'user' => (int) $t->user_id,
                'body' => $this->text('discussion', (int) $t->thread_id, $p->message ?? '', fn () => Content::fromXenforo($p->message ?? '', $this->byId(), $this->handles())),
                'created_at' => Carbon::createFromTimestamp((int) $t->post_date),
                'last_at' => $t->last_post_date ? Carbon::createFromTimestamp((int) $t->last_post_date) : null,
                'pinned' => ! empty($t->sticky), 'locked' => empty($t->discussion_open),
                'edited_at' => ! empty($p->last_edit_date) ? Carbon::createFromTimestamp((int) $p->last_edit_date) : null,
            ], [(int) $t->node_id], (int) $t->first_post_id);
        }

        return $rows->count();
    }

    protected function replies(): int
    {
        $rows = $this->t('post')->where('message_state', 'visible')->where('post_id', '>', $this->last('reply'))->orderBy('post_id')->limit(self::CHUNK)->get();
        foreach ($rows as $p) {
            $post = $this->target('discussion', (int) $p->thread_id);
            if ($post === null || $this->target('first_post', (int) $p->post_id)) {
                $this->remember('reply', (int) $p->post_id, 0);

                continue;
            }
            $this->reply((int) $p->post_id, $post, [
                'user' => (int) $p->user_id, 'body' => $this->text('reply', (int) $p->post_id, $p->message, fn () => Content::fromXenforo($p->message, $this->byId(), $this->handles())),
                'created_at' => Carbon::createFromTimestamp((int) $p->post_date),
                'edited_at' => ! empty($p->last_edit_date) ? Carbon::createFromTimestamp((int) $p->last_edit_date) : null,
            ]);
        }

        return $rows->count();
    }

    /** Reactions that count as positive (XenForo's own score), as upvotes. */
    protected function likes(): int
    {
        if (! $this->has('reaction_content')) {
            return 0;
        }
        $rows = $this->t('reaction_content')->where('content_type', 'post')->where('is_counted', 1)
            ->where('reaction_content_id', '>', $this->last('like'))->orderBy('reaction_content_id')->limit(self::CHUNK)->get();
        foreach ($rows as $r) {
            $this->vote((int) $r->content_id, (int) $r->reaction_user_id, Carbon::createFromTimestamp((int) $r->reaction_date));
            $this->remember('like', (int) $r->reaction_content_id, 1);
        }

        return $rows->count();
    }

    /** XenForo 2.2 question threads: the solution is the best answer. */
    protected function answers(): int
    {
        if (! $this->has('thread_question')) {
            return 0;
        }
        $n = 0;
        foreach ($this->t('thread_question')->where('solution_post_id', '>', 0)->get() as $q) {
            $post = $this->target('discussion', (int) $q->thread_id);
            $reply = $this->target('reply', (int) $q->solution_post_id);
            if ($post && $reply) {
                $n += DB::table('posts')->where('id', $post)->update(['solved_reply_id' => $reply]);
            }
        }

        return $n;
    }

    protected function polls(): int
    {
        if (! $this->has('poll') || ! $this->has('poll_response')) {
            return 0;
        }
        $rows = $this->t('poll')->where('content_type', 'thread')->where('poll_id', '>', $this->last('poll'))->orderBy('poll_id')->limit(self::CHUNK)->get();
        foreach ($rows as $p) {
            $post = $this->target('discussion', (int) $p->content_id);
            if ($post === null) {
                $this->remember('poll', (int) $p->poll_id, 0);

                continue;
            }
            $options = $this->t('poll_response')->where('poll_id', $p->poll_id)->orderBy('poll_response_id')->pluck('response', 'poll_response_id')->all();
            $votes = $this->has('poll_vote') ? $this->t('poll_vote')->where('poll_id', $p->poll_id)->get()->map(fn ($v) => [(int) $v->poll_response_id, (int) $v->user_id])->all() : [];
            $max = (int) ($p->max_votes ?? 1);
            $this->poll((int) $p->poll_id, $post, (string) $p->question, $options, $votes, $max === 0 ? count($options) : $max, ! empty($p->public_votes),
                ! empty($p->close_date) ? Carbon::createFromTimestamp((int) $p->close_date) : null);
        }

        return $rows->count();
    }

    /** XenForo serves avatars at data/avatars/o/<group>/<id>.jpg (group = id / 1000). */
    protected function avatars(): int
    {
        $from = rtrim((string) ($this->options['avatars_from'] ?? ''), '/');
        if ($from === '') {
            return 0;
        }
        $rows = $this->t('user')->where('avatar_date', '>', 0)->where('user_id', '>', $this->last('avatar'))->orderBy('user_id')->limit(50)->get(['user_id', 'avatar_date']);
        foreach ($rows as $u) {
            $this->remember('avatar', (int) $u->user_id, 1);
            $this->avatarFrom((int) $u->user_id, $from.'/data/avatars/o/'.intdiv((int) $u->user_id, 1000).'/'.$u->user_id.'.jpg?'.$u->avatar_date);
        }

        return $rows->count() === 50 ? self::CHUNK : $rows->count();
    }

    /** @return array<string, string> */
    private function handles(): array
    {
        return $this->handles ??= $this->handleMap($this->t('user')->pluck('username', 'user_id')->all());
    }

    /** @return array<int, string> */
    private function byId(): array
    {
        return $this->byId ??= $this->handlesById();
    }
}
