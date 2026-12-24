<?php

namespace Forumwright\Import;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Discourse (PostgreSQL): members (PBKDF2 passwords checked at first sign-in), admins and moderators, categories
 * as nested tags, topics, posts (Markdown), likes, accepted answers (the Solved plugin), polls and avatars.
 * Private messages, whispers, small action posts, deleted and system content stay behind.
 */
final class DiscourseImporter extends ForumImporter
{
    public const SOURCE = 'discourse';

    /** @var array<string, string>|null */
    private ?array $handles = null;

    public function survey(): array
    {
        return [
            'members' => $this->has('users') ? $this->t('users')->where('id', '>', 0)->where('staged', false)->count() : 0,
            'categories' => $this->has('categories') ? $this->t('categories')->count() : 0,
            'discussions' => $this->has('topics') ? $this->publicTopics($this->t('topics'))->count() : 0,
            'posts' => $this->has('posts') ? $this->t('posts')->whereNull('deleted_at')->where('post_type', 1)->count() : 0,
            'likes' => $this->has('post_actions') ? $this->t('post_actions')->where('post_action_type_id', 2)->whereNull('deleted_at')->count() : 0,
            'polls' => $this->has('polls') ? $this->t('polls')->count() : 0,
        ];
    }

    protected function areas(): array
    {
        return $this->has('categories') ? $this->t('categories')->get(['id', 'name', 'parent_category_id'])
            ->mapWithKeys(fn ($c) => [(int) $c->id => ['name' => (string) $c->name, 'parent' => (int) $c->parent_category_id ?: null]])->all() : [];
    }

    /** Discourse marks a category that not everyone may read; "login required" (off unless it's stored) closes the whole site. */
    protected function openAreas(): array
    {
        if (! $this->column('categories', 'read_restricted') || ! $this->has('site_settings') || $this->privateAsAWhole()) {
            return [];
        }

        return $this->t('categories')->where('read_restricted', false)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    protected function discussionsIn(int $area): iterable
    {
        return $area !== 0 ? $this->t('topics')->where('category_id', $area)->pluck('id') : [];
    }

    protected function users(): int
    {
        $rows = $this->t('users')->where('id', '>', max(0, $this->last('user')))->where('staged', false)->orderBy('id')->limit(self::CHUNK)->get();
        $emails = $this->t('user_emails')->whereIn('user_id', $rows->pluck('id')->all())->where('primary', true)->pluck('email', 'user_id');
        foreach ($rows as $u) {
            $legacy = null;
            if (! empty($u->password_hash) && ! empty($u->salt)) {
                // "$pbkdf2-sha256$i=600000,l=32$" on newer sites; 64000 rounds before that.
                $iterations = preg_match('/i=(\d+)/', (string) ($u->password_algorithm ?? ''), $m) ? (int) $m[1] : 64000;
                $legacy = ['algo' => 'pbkdf2_sha256', 'hash' => (string) $u->password_hash, 'salt' => (string) $u->salt, 'iterations' => $iterations];
            }
            $this->member((int) $u->id, [
                'username' => (string) $u->username, 'name' => $u->name ?: null, 'email' => (string) ($emails[$u->id] ?? ''),
                'verified' => (bool) $u->active, 'legacy' => $legacy, 'created_at' => $u->created_at, 'last_seen_at' => $u->last_seen_at,
                'suspended' => ! empty($u->suspended_till) && strtotime((string) $u->suspended_till) > time() ? 'Suspended on the old forum' : null,
            ]);
        }

        return $rows->count();
    }

    public function privateAsAWhole(): bool
    {
        $login = $this->has('site_settings') ? $this->t('site_settings')->where('name', 'login_required')->value('value') : null;

        return $login !== null && ! in_array($login, ['f', 'false'], true);
    }

    /** The groups that moderate a category. */
    protected function partStaff(): array
    {
        if (! $this->has('group_users')) {
            return [];
        }
        $groups = $this->has('category_moderation_groups') ? $this->t('category_moderation_groups')->get(['category_id', 'group_id'])
            : ($this->column('categories', 'reviewable_by_group_id') ? $this->t('categories')->whereNotNull('reviewable_by_group_id')->get(['id as category_id', 'reviewable_by_group_id as group_id']) : collect());
        $members = $this->t('group_users')->whereIn('group_id', $groups->pluck('group_id')->unique()->all())->where('user_id', '>', 0)->get(['group_id', 'user_id'])->groupBy('group_id');
        $out = [];
        foreach ($groups as $g) {
            foreach ($members[$g->group_id] ?? [] as $u) {
                $out[(int) $u->user_id] = ['admin' => false, 'areas' => [...$out[(int) $u->user_id]['areas'] ?? [], (int) $g->category_id]];
            }
        }

        return $out;
    }

    protected function staff(): int
    {
        $n = 0;
        foreach ($this->t('users')->where('id', '>', 0)->where(fn ($q) => $q->where('admin', true)->orWhere('moderator', true))->get(['id', 'admin']) as $u) {
            $n += $this->role((int) $u->id, $u->admin ? 'admin' : 'moderator');
        }

        return $n;
    }

    protected function tags(): int
    {
        foreach ($this->t('categories')->orderByRaw('parent_category_id is not null')->orderBy('position')->get() as $c) {
            $this->tag((int) $c->id, (string) $c->name, $c->parent_category_id ? (int) $c->parent_category_id : null, (string) $c->color, (string) ($c->description ?? ''), (int) $c->position, (string) $c->slug);
        }

        return 0;
    }

    protected function discussions(): int
    {
        $rows = $this->publicTopics($this->t('topics'))->where('id', '>', $this->last('discussion'))->orderBy('id')->limit(self::CHUNK)->get();
        $first = $this->t('posts')->whereIn('topic_id', $rows->pluck('id')->all())->where('post_number', 1)->get()->keyBy('topic_id');
        foreach ($rows as $t) {
            $p = $first->get($t->id);
            $this->discussion((int) $t->id, [
                'title' => (string) $t->title, 'user' => (int) $t->user_id,
                'body' => $this->text('discussion', (int) $t->id, $p->raw ?? '', fn () => Content::fromDiscourse($p->raw ?? '', $this->handles())),
                'created_at' => $t->created_at, 'last_at' => $t->bumped_at ?? $t->created_at,
                'pinned' => ! empty($t->pinned_at), 'locked' => ! empty($t->closed) || ! empty($t->archived),
                'edited_at' => null,
            ], array_filter([(int) $t->category_id]), $p ? (int) $p->id : null);
        }

        return $rows->count();
    }

    protected function replies(): int
    {
        $rows = $this->t('posts')->whereNull('deleted_at')->where('post_type', 1)->where('id', '>', $this->last('reply'))->orderBy('id')->limit(self::CHUNK)->get();
        foreach ($rows as $p) {
            $post = $this->target('discussion', (int) $p->topic_id);
            if ($post === null || (int) $p->post_number === 1) {
                $this->remember('reply', (int) $p->id, 0);

                continue;
            }
            $this->reply((int) $p->id, $post, [
                'user' => (int) $p->user_id, 'body' => $this->text('reply', (int) $p->id, $p->raw, fn () => Content::fromDiscourse($p->raw, $this->handles())),
                'created_at' => $p->created_at, 'hidden' => ! empty($p->hidden),
            ]);
        }

        return $rows->count();
    }

    protected function likes(): int
    {
        if (! $this->has('post_actions')) {
            return 0;
        }
        $rows = $this->t('post_actions')->where('post_action_type_id', 2)->whereNull('deleted_at')->where('id', '>', $this->last('like'))->orderBy('id')->limit(self::CHUNK)->get();
        foreach ($rows as $a) {
            $this->vote((int) $a->post_id, (int) $a->user_id, $a->created_at);
            $this->remember('like', (int) $a->id, 1);
        }

        return $rows->count();
    }

    /** The Solved plugin keeps the accepted answer in a topic custom field. */
    protected function answers(): int
    {
        if (! $this->has('topic_custom_fields')) {
            return 0;
        }
        $n = 0;
        foreach ($this->t('topic_custom_fields')->where('name', 'accepted_answer_post_id')->get(['topic_id', 'value']) as $f) {
            $post = $this->target('discussion', (int) $f->topic_id);
            $reply = $this->target('reply', (int) $f->value);
            if ($post && $reply) {
                $n += DB::table('posts')->where('id', $post)->update(['solved_reply_id' => $reply]);
            }
        }

        return $n;
    }

    protected function polls(): int
    {
        if (! $this->has('polls') || ! $this->has('poll_options')) {
            return 0;
        }
        $rows = $this->t('polls')->where('id', '>', $this->last('poll'))->orderBy('id')->limit(self::CHUNK)->get();
        foreach ($rows as $p) {
            $post = $this->target('first_post', (int) $p->post_id);
            if ($post === null) {
                $this->remember('poll', (int) $p->id, 0);

                continue;
            }
            $options = $this->t('poll_options')->where('poll_id', $p->id)->orderBy('id')->pluck('html', 'id')->map(fn ($h) => html_entity_decode(strip_tags((string) $h)))->all();
            $votes = $this->has('poll_votes') ? $this->t('poll_votes')->where('poll_id', $p->id)->get()->map(fn ($v) => [(int) $v->poll_option_id, (int) $v->user_id])->all() : [];
            $multi = (int) ($p->type ?? 0) === 1;
            $this->poll((int) $p->id, $post, (string) ($p->title ?? '') ?: __('forumwright::polls.label'), $options, $votes,
                $multi ? max(2, (int) ($p->max ?? count($options))) : 1, (int) ($p->visibility ?? 0) === 1, $p->close_at ?? null);
        }

        return $rows->count();
    }

    /** Discourse avatars: /user_avatar/<host>/<username>/240/<upload id>.png, through the site's own address. */
    protected function avatars(): int
    {
        $from = rtrim((string) ($this->options['avatars_from'] ?? ''), '/');
        if ($from === '') {
            return 0;
        }
        $host = (string) parse_url($from, PHP_URL_HOST);
        $rows = $this->t('users')->where('id', '>', max(0, $this->last('avatar')))->whereNotNull('uploaded_avatar_id')->orderBy('id')->limit(50)->get(['id', 'username', 'uploaded_avatar_id']);
        foreach ($rows as $u) {
            $this->remember('avatar', (int) $u->id, 1);
            $this->avatarFrom((int) $u->id, $from.'/user_avatar/'.$host.'/'.strtolower((string) $u->username).'/240/'.$u->uploaded_avatar_id.'.png');
        }

        return $rows->count() === 50 ? self::CHUNK : $rows->count();
    }

    /** Public topics: regular ones (not private messages), visible, not deleted. */
    private function publicTopics(Builder $q): Builder
    {
        return $q->where('archetype', 'regular')->where('visible', true)->whereNull('deleted_at')->where('user_id', '>', 0)
            ->where(fn ($q) => $q->whereNull('subtype')->orWhere('subtype', '!=', 'system_message'));
    }

    /** @return array<string, string> */
    private function handles(): array
    {
        return $this->handles ??= $this->handleMap($this->t('users')->where('id', '>', 0)->pluck('username', 'id')->all());
    }
}
