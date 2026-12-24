<?php

namespace Forumwright\Import;

use Illuminate\Support\Carbon;

/**
 * phpBB 3.x: members (bcrypt passwords as they are, older phpass ones checked at first sign-in), Administrators and
 * Global moderators, categories and forums as nested tags, topics, posts, polls and avatars. Bots, link forums and
 * unapproved or deleted posts stay behind.
 */
final class PhpbbImporter extends ForumImporter
{
    public const SOURCE = 'phpbb';

    /** phpBB's own user for someone who isn't signed in. */
    private const GUEST = 1;

    /** @var array<string, string>|null */
    private ?array $handles = null;

    public function survey(): array
    {
        return [
            'members' => $this->has('users') ? $this->t('users')->where('user_type', '!=', 2)->count() : 0,
            'forums' => $this->has('forums') ? $this->t('forums')->where('forum_type', '!=', 2)->count() : 0,
            'discussions' => $this->has('topics') ? $this->t('topics')->where('topic_visibility', 1)->count() : 0,
            'posts' => $this->has('posts') ? $this->t('posts')->where('post_visibility', 1)->count() : 0,
            'polls' => $this->has('topics') ? $this->t('topics')->where('poll_title', '!=', '')->count() : 0,
        ];
    }

    protected function areas(): array
    {
        return $this->has('forums') ? $this->t('forums')->get(['forum_id', 'forum_name', 'forum_type', 'parent_id'])
            ->mapWithKeys(fn ($f) => [(int) $f->forum_id => ['name' => (int) $f->forum_type === 2 ? null : html_entity_decode((string) $f->forum_name), 'parent' => (int) $f->parent_id ?: null]])->all() : [];
    }

    /**
     * What phpBB lets the user "Anonymous" (1) do, from that user's own rules and its groups', with roles written out. A forum
     * is open when both seeing it and reading it are a Yes somewhere and a Never nowhere, and it has no password.
     */
    protected function openAreas(): array
    {
        foreach (['forums', 'acl_options', 'acl_groups', 'acl_users', 'acl_roles_data', 'user_group'] as $table) {
            if (! $this->has($table)) {
                return [];
            }
        }
        $options = $this->t('acl_options')->whereIn('auth_option', ['f_list', 'f_read'])->pluck('auth_option', 'auth_option_id')->all();
        if (count($options) !== 2 || ! $this->column('forums', 'forum_password')) {
            return [];
        }
        $groups = $this->t('user_group')->where('user_id', self::GUEST)->where('user_pending', 0)->pluck('group_id')->all();
        $columns = ['forum_id', 'auth_option_id', 'auth_role_id', 'auth_setting'];
        $rules = $this->t('acl_users')->where('user_id', self::GUEST)->get($columns)->concat($this->t('acl_groups')->whereIn('group_id', $groups)->get($columns));
        $roles = $this->t('acl_roles_data')->whereIn('role_id', $rules->pluck('auth_role_id')->filter()->unique()->all())->whereIn('auth_option_id', array_keys($options))->get()->groupBy('role_id');
        $yes = $never = [];
        foreach ($rules as $rule) {
            foreach ((int) $rule->auth_role_id !== 0 ? $roles->get($rule->auth_role_id, []) : [$rule] as $r) {
                if (isset($options[$r->auth_option_id])) {
                    if ((int) $r->auth_setting === 1) {
                        $yes[(int) $rule->forum_id][$options[$r->auth_option_id]] = true;
                    } elseif ((int) $r->auth_setting === 0) {
                        $never[(int) $rule->forum_id] = true;
                    }
                }
            }
        }

        return $this->t('forums')->where('forum_password', '')->pluck('forum_id')->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => count($yes[$id] ?? []) === 2 && ! isset($never[$id]))->values()->all();
    }

    protected function discussionsIn(int $area): iterable
    {
        return $area !== 0 ? $this->t('topics')->where('forum_id', $area)->pluck('topic_id') : [];
    }

    protected function users(): int
    {
        $rows = $this->t('users')->where('user_type', '!=', 2)->where('user_id', '>', $this->last('user'))->orderBy('user_id')->limit(self::CHUNK)->get();
        foreach ($rows as $u) {
            $hash = (string) $u->user_password;
            $this->member((int) $u->user_id, [
                'username' => (string) $u->username, 'email' => (string) $u->user_email, 'verified' => (int) $u->user_type !== 1,
                'password' => str_starts_with($hash, '$2') ? $hash : null,
                'legacy' => preg_match('/^\$[HP]\$/', $hash) ? ['algo' => 'phpass', 'hash' => $hash] : null,
                'created_at' => Carbon::createFromTimestamp((int) $u->user_regdate),
                'last_seen_at' => $u->user_lastvisit ? Carbon::createFromTimestamp((int) $u->user_lastvisit) : null,
            ]);
        }

        return $rows->count();
    }

    /** The moderators phpBB lists at a forum: people, and groups. */
    protected function partStaff(): array
    {
        if (! $this->has('moderator_cache') || ! $this->has('user_group')) {
            return [];
        }
        $rows = $this->t('moderator_cache')->get(['forum_id', 'user_id', 'group_id']);
        $members = $this->t('user_group')->whereIn('group_id', $rows->pluck('group_id')->filter()->unique()->all())->where('user_pending', 0)->get(['group_id', 'user_id'])->groupBy('group_id');
        $out = [];
        foreach ($rows as $r) {
            foreach ((int) $r->user_id !== 0 ? [$r->user_id] : ($members[$r->group_id] ?? collect())->pluck('user_id') as $user) {
                $out[(int) $user] = ['admin' => false, 'areas' => [...$out[(int) $user]['areas'] ?? [], (int) $r->forum_id]];
            }
        }

        return $out;
    }

    protected function staff(): int
    {
        if (! $this->has('groups') || ! $this->has('user_group')) {
            return 0;
        }
        $groups = $this->t('groups')->whereIn('group_name', ['ADMINISTRATORS', 'GLOBAL_MODERATORS'])->pluck('group_name', 'group_id');
        $n = 0;
        foreach ($this->t('user_group')->whereIn('group_id', $groups->keys()->all())->where('user_pending', 0)->get() as $g) {
            $n += $this->role((int) $g->user_id, $groups[$g->group_id] === 'ADMINISTRATORS' ? 'admin' : 'moderator');
        }

        return $n;
    }

    protected function tags(): int
    {
        foreach ($this->t('forums')->where('forum_type', '!=', 2)->orderBy('left_id')->get() as $f) {
            $this->tag((int) $f->forum_id, html_entity_decode((string) $f->forum_name), (int) $f->parent_id ?: null, null, (string) $f->forum_desc, (int) $f->left_id);
        }

        return 0;
    }

    protected function discussions(): int
    {
        $rows = $this->t('topics')->where('topic_visibility', 1)->where('topic_id', '>', $this->last('discussion'))->orderBy('topic_id')->limit(self::CHUNK)->get();
        $first = $this->t('posts')->whereIn('post_id', $rows->pluck('topic_first_post_id')->all())->get()->keyBy('post_id');
        foreach ($rows as $t) {
            $p = $first->get($t->topic_first_post_id);
            $this->discussion((int) $t->topic_id, [
                'title' => html_entity_decode((string) $t->topic_title), 'user' => (int) $t->topic_poster,
                'body' => $this->text('discussion', (int) $t->topic_id, $p->post_text ?? '', fn () => Content::fromPhpbb($p->post_text ?? '', (string) ($p->bbcode_uid ?? ''), $this->handles())),
                'created_at' => Carbon::createFromTimestamp((int) $t->topic_time),
                'last_at' => $t->topic_last_post_time ? Carbon::createFromTimestamp((int) $t->topic_last_post_time) : null,
                'pinned' => (int) $t->topic_type > 0, 'locked' => (int) $t->topic_status === 1,
                'edited_at' => ! empty($p->post_edit_time) ? Carbon::createFromTimestamp((int) $p->post_edit_time) : null,
            ], [(int) $t->forum_id], (int) $t->topic_first_post_id);
        }

        return $rows->count();
    }

    protected function replies(): int
    {
        $rows = $this->t('posts')->where('post_visibility', 1)->where('post_id', '>', $this->last('reply'))->orderBy('post_id')->limit(self::CHUNK)->get();
        foreach ($rows as $p) {
            $post = $this->target('discussion', (int) $p->topic_id);
            if ($post === null || $this->target('first_post', (int) $p->post_id)) {
                $this->remember('reply', (int) $p->post_id, 0);

                continue;
            }
            $this->reply((int) $p->post_id, $post, [
                'user' => (int) $p->poster_id, 'body' => $this->text('reply', (int) $p->post_id, $p->post_text, fn () => Content::fromPhpbb($p->post_text, (string) $p->bbcode_uid, $this->handles())),
                'created_at' => Carbon::createFromTimestamp((int) $p->post_time),
                'edited_at' => ! empty($p->post_edit_time) ? Carbon::createFromTimestamp((int) $p->post_edit_time) : null,
            ]);
        }

        return $rows->count();
    }

    protected function likes(): int
    {
        return 0; // phpBB has no likes of its own
    }

    protected function answers(): int
    {
        return 0;
    }

    protected function polls(): int
    {
        $rows = $this->t('topics')->where('poll_title', '!=', '')->where('topic_id', '>', $this->last('poll'))->orderBy('topic_id')->limit(self::CHUNK)->get();
        foreach ($rows as $t) {
            $post = $this->target('discussion', (int) $t->topic_id);
            if ($post === null) {
                $this->remember('poll', (int) $t->topic_id, 0);

                continue;
            }
            $options = $this->t('poll_options')->where('topic_id', $t->topic_id)->orderBy('poll_option_id')->pluck('poll_option_text', 'poll_option_id')->map(fn ($x) => html_entity_decode((string) $x))->all();
            $votes = $this->t('poll_votes')->where('topic_id', $t->topic_id)->get()->map(fn ($v) => [(int) $v->poll_option_id, (int) $v->vote_user_id])->all();
            $ends = (int) $t->poll_length > 0 ? Carbon::createFromTimestamp((int) $t->poll_start + (int) $t->poll_length) : null;
            $this->poll((int) $t->topic_id, $post, html_entity_decode((string) $t->poll_title), $options, $votes, max(1, (int) $t->poll_max_options), false, $ends);
        }

        return $rows->count();
    }

    protected function avatars(): int
    {
        $from = rtrim((string) ($this->options['avatars_from'] ?? ''), '/');
        if ($from === '') {
            return 0;
        }
        $rows = $this->t('users')->where('user_avatar', '!=', '')->where('user_id', '>', $this->last('avatar'))->orderBy('user_id')->limit(50)->get(['user_id', 'user_avatar', 'user_avatar_type']);
        foreach ($rows as $u) {
            $this->remember('avatar', (int) $u->user_id, 1);
            $url = match ((string) $u->user_avatar_type) {
                'avatar.driver.remote', '2' => (string) $u->user_avatar,
                'avatar.driver.upload', '1' => $from.'/download/file.php?avatar='.rawurlencode((string) $u->user_avatar),
                default => '',
            };
            if ($url !== '') {
                $this->avatarFrom((int) $u->user_id, $url);
            }
        }

        return $rows->count() === 50 ? self::CHUNK : $rows->count();
    }

    /** @return array<string, string> */
    private function handles(): array
    {
        return $this->handles ??= $this->handleMap($this->t('users')->pluck('username', 'user_id')->all());
    }
}
