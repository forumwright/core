<?php

namespace Forumwright\Import;

use Forumwright\Members\Avatars;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Notifications\Mentions;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Brings a Flarum forum over: members (with their passwords: both use bcrypt), staff roles, tags, discussions,
 * replies, likes, best answers, FoF polls and avatars. It only ever reads the old database. Everything brought
 * over is written to import_map, so running it again resumes where it stopped and catches up with anything new,
 * without doubles. Nothing goes through posting: no spam checks, notifications or federation for old content.
 */
final class FlarumImporter extends ForumImporter
{
    public const SOURCE = 'flarum';

    /** @var array<string, string>|null lowercase old name => new handle, for mentions */
    private ?array $handles = null;

    /** @var list<string>|null */
    private ?array $guests = null;

    /**
     * The old forum's size, to check the connection and show what's coming.
     *
     * @return array<string, int>
     */
    public function survey(): array
    {
        $count = fn (string $t, ?\Closure $w = null) => $this->has($t) ? (int) tap($this->t($t), fn ($q) => $w ? $w($q) : null)->count() : 0;

        return [
            'members' => $count('users'),
            'tags' => $count('tags'),
            'discussions' => $count('discussions', fn ($q) => $this->publicDiscussions($q)),
            'posts' => $count('posts', fn ($q) => $q->where('type', 'comment')),
            'likes' => $count('post_likes'),
            'polls' => $count('polls'),
        ];
    }

    protected function areas(): array
    {
        return $this->has('tags') ? $this->t('tags')->get(['id', 'name', 'parent_id'])
            ->mapWithKeys(fn ($t) => [(int) $t->id => ['name' => (string) $t->name, 'parent' => (int) $t->parent_id ?: null]])->all() : [];
    }

    /** As Flarum's Tags does it: the site's "View forum", or for a restricted tag the tag's own, for guests (group 2). */
    protected function openAreas(): array
    {
        if (! $this->column('tags', 'is_restricted')) {
            return [];
        }
        $guests = $this->guests();

        return $this->t('tags')->whereNotNull('is_restricted')->get(['id', 'is_restricted'])
            ->filter(fn ($t) => in_array($t->is_restricted ? 'tag'.$t->id.'.viewForum' : 'viewForum', $guests, true))->map(fn ($t) => (int) $t->id)->values()->all();
    }

    public function privateAsAWhole(): bool
    {
        return $this->has('group_permission') && ! in_array('viewForum', $this->guests(), true);
    }

    protected function openWithoutArea(): bool
    {
        return in_array('viewForum', $this->guests(), true);
    }

    protected function discussionsIn(int $area): iterable
    {
        if (! $this->has('discussion_tag')) {
            return [];
        }

        return $area !== 0 ? $this->t('discussion_tag')->where('tag_id', $area)->pluck('discussion_id')
            : $this->t('discussions')->whereNotIn('id', $this->t('discussion_tag')->select('discussion_id'))->pluck('id');
    }

    /** @return list<string> what guests may do there */
    private function guests(): array
    {
        return $this->guests ??= $this->has('group_permission')
            ? $this->t('group_permission')->where('group_id', 2)->where('permission', 'like', '%viewForum')->pluck('permission')->map(fn ($p) => (string) $p)->all() : [];
    }

    protected function users(): int
    {
        $rows = $this->t('users')->where('id', '>', $this->last('user'))->orderBy('id')->limit(self::CHUNK)->get();
        $nickname = $this->column('users', 'nickname');
        foreach ($rows as $u) {
            $existing = User::query()->where('email', $u->email)->value('id');
            if ($existing) {
                $this->remember('user', (int) $u->id, (int) $existing);

                continue;
            }
            $joined = $u->joined_at ?? now();
            $id = DB::table('users')->insertGetId([
                'handle' => $this->handleFor((string) $u->username),
                'display_name' => mb_substr((string) (($nickname ? $u->nickname : null) ?: $u->username), 0, 80),
                'email' => (string) $u->email,
                'email_verified_at' => $u->is_email_confirmed ? $joined : null,
                'password' => (string) $u->password, // Flarum's bcrypt hash: the same password works here
                'trust_level' => $u->is_email_confirmed ? 1 : 0,
                'suspended_at' => ! empty($u->suspended_until) && strtotime((string) $u->suspended_until) > time() ? now() : null,
                'suspended_reason' => ! empty($u->suspended_until) && strtotime((string) $u->suspended_until) > time() ? mb_substr((string) ($u->suspend_reason ?? 'Suspended on the old forum'), 0, 255) : null,
                'last_seen_at' => $u->last_seen_at ?? null,
                'created_at' => $joined, 'updated_at' => now(),
            ]);
            $this->remember('user', (int) $u->id, $id, made: true);
        }

        return $rows->count();
    }

    /** Flarum's Admins (group 1) and Mods (group 4) keep their roles here, unless the import says not to. */
    protected function staff(): int
    {
        if (! ($this->options['keep_staff'] ?? true) || ! $this->has('group_user')) {
            return 0;
        }
        $roles = DB::table('roles')->whereIn('key', ['admin', 'moderator'])->pluck('id', 'key');
        $n = 0;
        foreach ($this->t('group_user')->whereIn('group_id', [1, 4])->get() as $g) {
            $uid = $this->target('user', (int) $g->user_id);
            $role = $roles[(int) $g->group_id === 1 ? 'admin' : 'moderator'] ?? null;
            if ($uid && $role) {
                $n += DB::table('role_user')->insertOrIgnore(['role_id' => $role, 'user_id' => $uid, 'created_at' => now()]);
            }
        }

        return $n;
    }

    protected function tags(): int
    {
        $rows = $this->t('tags')->orderByRaw('parent_id is not null')->orderBy('position')->orderBy('id')->get();
        $n = 0;
        foreach ($rows as $t) {
            $new = $this->target('tag', (int) $t->id) === null;
            $this->tag((int) $t->id, (string) $t->name, (int) $t->parent_id ?: null, (string) $t->color, (string) $t->description, (int) $t->position, (string) $t->slug);
            $n += $new ? 1 : 0;
        }

        return min($n, self::CHUNK - 1); // one pass does every tag
    }

    protected function discussions(): int
    {
        $rows = $this->publicDiscussions($this->t('discussions'))->where('id', '>', $this->last('discussion'))->orderBy('id')->limit(self::CHUNK)->get();
        $first = $this->t('posts')->whereIn('id', $rows->pluck('first_post_id')->filter()->all())->get()->keyBy('id');
        $tagsOf = $this->has('discussion_tag') ? $this->t('discussion_tag')->whereIn('discussion_id', $rows->pluck('id')->all())->get()->groupBy('discussion_id') : collect();
        $primary = $this->has('tags') ? $this->t('tags')->where('is_primary', 1)->pluck('id')->map(fn ($x) => (int) $x)->all() : [];
        foreach ($rows as $d) {
            $p = $first->get($d->first_post_id);
            $body = $this->text('discussion', (int) $d->id, $p->content ?? '', fn () => Content::fromFlarum($p->content ?? '', $this->handles()));
            $created = $d->created_at ?? now();
            $tags = array_map(fn ($r) => (int) $r->tag_id, $tagsOf->get($d->id)?->all() ?? []);
            $this->insert('posts', 'discussion '.(int) $d->id, [
                'group_id' => null, 'user_id' => $this->target('user', (int) $d->user_id), 'kind' => Post::THREAD,
                'title' => mb_substr((string) $d->title, 0, 160), 'body' => $body,
                'score' => 0, 'replies_count' => 0, 'hot_rank' => 0,
                'last_reply_at' => $d->last_posted_at ?? $created,
                'pinned_at' => ! empty($d->is_sticky) ? $created : null, 'pinned' => ! empty($d->is_sticky), 'locked_at' => ! empty($d->is_locked) ? $created : null,
                'hidden_at' => $d->hidden_at ?? null, 'hidden_reason' => ! empty($d->hidden_at) ? 'hidden on the old forum' : null,
                'edited_at' => $p->edited_at ?? null, 'created_at' => $created, 'updated_at' => now(),
            ], function (int $id) use ($d, $p, $tags, $primary): void {
                $this->remember('discussion', (int) $d->id, $id);
                if ($p) {
                    $this->remember('first_post', (int) $p->id, $id);
                }
                $this->place($id, array_values(array_unique([...array_intersect($tags, $primary), ...$tags]))); // the old primary tag first
            });
        }

        return $rows->count();
    }

    protected function replies(): int
    {
        $rows = $this->t('posts')->where('type', 'comment')->where('id', '>', $this->last('reply'))
            ->when($this->column('posts', 'is_private'), fn ($q) => $q->where('is_private', 0))->orderBy('id')->limit(self::CHUNK)->get();
        foreach ($rows as $r) {
            $post = $this->target('discussion', (int) $r->discussion_id);
            if ($post === null || $this->target('first_post', (int) $r->id)) {
                $this->remember('reply', (int) $r->id, 0); // a first post (already the body), or a discussion not brought over

                continue;
            }
            $body = $this->text('reply', (int) $r->id, $r->content, fn () => Content::fromFlarum($r->content, $this->handles()));
            $this->insert('replies', 'reply '.(int) $r->id, [
                'post_id' => $post, 'user_id' => $this->target('user', (int) $r->user_id), 'parent_id' => null,
                'body' => $body, 'score' => 0, 'children_count' => 0,
                'hidden_at' => $r->hidden_at ?? null, 'hidden_reason' => ! empty($r->hidden_at) ? 'hidden on the old forum' : null,
                'edited_at' => $r->edited_at ?? null, 'created_at' => $r->created_at ?? now(), 'updated_at' => now(),
            ], fn (int $id) => $this->remember('reply', (int) $r->id, $id));
        }

        return $rows->count();
    }

    protected function likes(): int
    {
        if (! $this->has('post_likes')) {
            return 0;
        }
        $offset = (int) (self::status()['counts']['likes'] ?? 0);
        $rows = $this->t('post_likes')->orderBy('post_id')->orderBy('user_id')->offset($offset)->limit(self::CHUNK)->get();
        foreach ($rows as $l) {
            $uid = $this->target('user', (int) $l->user_id);
            $post = $this->target('first_post', (int) $l->post_id);
            $reply = $post ? null : $this->target('reply', (int) $l->post_id);
            if ($uid && ($post || $reply)) {
                DB::table('votes')->insertOrIgnore(['subject_type' => $post ? 'post' : 'reply', 'subject_id' => $post ?: $reply, 'user_id' => $uid, 'created_at' => $l->created_at ?? now()]);
            }
        }

        return $rows->count();
    }

    protected function answers(): int
    {
        if (! $this->column('discussions', 'best_answer_post_id')) {
            return 0;
        }
        $n = 0;
        foreach ($this->t('discussions')->whereNotNull('best_answer_post_id')->get(['id', 'best_answer_post_id']) as $d) {
            $post = $this->target('discussion', (int) $d->id);
            $reply = $this->target('reply', (int) $d->best_answer_post_id);
            if ($post && $reply) {
                $n += DB::table('posts')->where('id', $post)->update(['solved_reply_id' => $reply]);
            }
        }

        return $n;
    }

    /** FoF Polls: the question, its options and who voted. */
    protected function polls(): int
    {
        if (! $this->has('polls') || ! $this->has('poll_options')) {
            return 0;
        }
        $rows = $this->t('polls')->where('id', '>', $this->last('poll'))->orderBy('id')->limit(self::CHUNK)->get();
        foreach ($rows as $p) {
            $post = $this->column('polls', 'post_id') && $p->post_id ? $this->target('first_post', (int) $p->post_id) : ($this->column('polls', 'discussion_id') ? $this->target('discussion', (int) $p->discussion_id) : null);
            if ($post === null || DB::table('polls')->where('post_id', $post)->exists()) {
                $this->remember('poll', (int) $p->id, 0);

                continue;
            }
            $options = $this->t('poll_options')->where('poll_id', $p->id)->orderBy('id')->get();
            $multi = ! empty($p->allow_multiple_votes);
            DB::transaction(function () use ($p, $post, $options, $multi): void { // its votes too, or none of it
                $pid = DB::table('polls')->insertGetId([
                    'post_id' => $post, 'question' => mb_substr((string) $p->question, 0, 200),
                    'max_choices' => $multi ? max(2, (int) ($p->max_votes ?? 0) ?: $options->count()) : 1,
                    'public_votes' => ! empty($p->public_poll), 'ends_at' => $p->end_date ?? null, 'voters_count' => 0,
                    'created_at' => $p->created_at ?? now(), 'updated_at' => now(),
                ]);
                $optionMap = [];
                foreach ($options->take(10)->values() as $i => $o) {
                    $optionMap[(int) $o->id] = DB::table('poll_options')->insertGetId(['poll_id' => $pid, 'text' => mb_substr((string) $o->answer, 0, 120), 'position' => $i, 'votes_count' => 0]);
                }
                if ($this->has('poll_votes')) {
                    foreach ($this->t('poll_votes')->where('poll_id', $p->id)->get() as $v) {
                        $uid = $this->target('user', (int) $v->user_id);
                        $oid = $optionMap[(int) $v->option_id] ?? null;
                        if ($uid && $oid) {
                            DB::table('poll_votes')->insertOrIgnore(['poll_id' => $pid, 'option_id' => $oid, 'user_id' => $uid, 'created_at' => $v->created_at ?? now()]);
                        }
                    }
                }
                foreach ($optionMap as $oid) {
                    DB::table('poll_options')->where('id', $oid)->update(['votes_count' => DB::table('poll_votes')->where('option_id', $oid)->count()]);
                }
                DB::table('polls')->where('id', $pid)->update(['voters_count' => DB::table('poll_votes')->where('poll_id', $pid)->distinct()->count('user_id')]);
                DB::table('posts')->where('id', $post)->update(['has_poll' => true]);
                $this->remember('poll', (int) $p->id, $pid);
            });
        }

        return $rows->count();
    }

    /** Avatars, from the old forum's address (assets/avatars), when the import was given one. */
    protected function avatars(): int
    {
        $from = rtrim((string) ($this->options['avatars_from'] ?? ''), '/');
        if ($from === '' || ! preg_match('#^https?://#', $from)) {
            return 0;
        }
        $rows = $this->t('users')->whereNotNull('avatar_url')->where('id', '>', $this->last('avatar'))->orderBy('id')->limit(50)->get(['id', 'avatar_url']);
        foreach ($rows as $u) {
            $this->remember('avatar', (int) $u->id, 1);
            $uid = $this->target('user', (int) $u->id);
            $user = $uid ? User::query()->find($uid) : null;
            if ($user === null || $user->avatar_path) {
                continue;
            }
            $url = str_starts_with((string) $u->avatar_url, 'http') ? (string) $u->avatar_url : $from.'/assets/avatars/'.ltrim((string) $u->avatar_url, '/');
            try {
                $res = Http::timeout(8)->connectTimeout(4)->get($url);
                if ($res->successful() && strlen($res->body()) < 4_000_000) {
                    $tmp = tempnam(sys_get_temp_dir(), 'fwav');
                    file_put_contents($tmp, $res->body());
                    app(Avatars::class)->store($user, new UploadedFile($tmp, basename($url), null, null, true));
                    @unlink($tmp);
                }
            } catch (Throwable) {
                // A missing picture is no reason to stop: the member keeps their initials.
            }
        }

        return $rows->count() === 50 ? self::CHUNK : $rows->count(); // keep going while there are more
    }

    /** @return array<string, string> */
    private function handles(): array
    {
        if ($this->handles !== null) {
            return $this->handles;
        }
        $pairs = DB::table('import_map')->join('users', 'users.id', '=', 'import_map.target_id')
            ->where('import_map.source', self::SOURCE)->where('import_map.kind', 'user')->pluck('users.handle', 'import_map.source_id');
        $out = [];
        $nickname = $this->column('users', 'nickname');
        foreach ($this->t('users')->get(array_filter(['id', 'username', $nickname ? 'nickname' : null])) as $u) {
            if (isset($pairs[$u->id])) {
                $out[mb_strtolower((string) $u->username)] = (string) $pairs[$u->id];
                if ($nickname && $u->nickname) {
                    $out[mb_strtolower((string) $u->nickname)] = (string) $pairs[$u->id];
                }
            }
        }

        return $this->handles = $out;
    }

    private function publicDiscussions(Builder $q): Builder
    {
        return $q->when($this->column('discussions', 'is_private'), fn ($q) => $q->where('is_private', 0))
            ->when($this->column('discussions', 'is_approved'), fn ($q) => $q->where('is_approved', 1));
    }
}
