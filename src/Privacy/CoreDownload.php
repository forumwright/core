<?php

namespace Forumwright\Privacy;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\TwoFactor;
use Forumwright\Access\WayIn;
use Forumwright\Content\RichText;
use Forumwright\Federation\BlueskyAnswers;
use Forumwright\Forum\TagAccess;
use Forumwright\Joining\Answers;
use Forumwright\Knowledge\Download;
use Forumwright\Members\Connections;
use Forumwright\Members\ExportZip;
use Forumwright\Members\FirstLooks;
use Forumwright\Members\MuteTargets;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Page;
use Forumwright\Models\PagePicture;
use Forumwright\Models\Participant;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Pages\Pictures;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What core puts in a member's own download, and for every table it keeps about people: which file it's in, or why it
 * isn't. A test fills every table and looks for each value in the zip.
 *
 * Only what is theirs: other people appear by @handle, never with their words, email or address. No keys or passwords.
 */
final class CoreDownload
{
    private const CHUNK = 500;

    private const SECRET = 'It lets someone sign in or act as them.';

    public static function declare(PersonalData $d): void
    {
        $d->inDownload('profile.json', 'mail_senders', 'role_user', 'import_invites', 'opening_emails', 'joining_answers', 'passkeys', 'fed_bluesky_accounts', 'fed_reached',
            'users.handle', 'users.display_name', 'users.email', 'users.email_verified_at', 'users.pending_email', 'users.email_problem', 'users.email_problem_said', 'users.email_problem_at',
            'users.avatar_path', 'users.banner_path', 'users.banner_focus', 'users.cover_color', 'users.bio', 'users.pronouns', 'users.location', 'users.website', 'users.locale', 'users.time_zone', 'users.time_zone_fixed',
            'users.followers_count', 'users.following_count', 'users.trust_level', 'users.trust_locked', 'users.awaiting_approval_at', 'users.early_in_at', 'users.suspended_at', 'users.suspended_reason', 'users.signed_out_at',
            'users.messages_from', 'users.share_read_receipts', 'users.share_typing', 'users.show_online', 'users.online_to', 'users.last_seen_at',
            'users.notify_message_email', 'users.notify_digest', 'users.notify_prefs', 'users.last_digest_at', 'users.fed_share', 'users.first_looks', 'users.created_at')
            ->inDownload('professional_profile.json', 'dossiers', 'dossier_entries', 'dossier_skills')
            ->inDownload('sign_ins.json', 'sessions')
            ->inDownload('posts.json', 'posts', 'polls', 'poll_options', 'post_images', 'post_tag')
            ->inDownload('replies.json', 'replies')
            ->inDownload('waiting_emails.json', 'mail_waiting')
            ->inDownload('messages.json', 'messages')
            ->inDownload('conversations.json', 'conversations', 'conversation_participants')
            ->inDownload('votes.json', 'votes', 'poll_votes')
            ->inDownload('reactions.json', 'reactions', 'message_reactions')
            ->inDownload('follows.json', 'follows', 'tag_follows', 'fed_followers', 'user_blocks', 'member_mutes')
            ->inDownload('connections.json', 'connections', 'member_labels')
            ->inDownload('groups.json', 'groups', 'group_members', 'group_invites')
            ->inDownload('courses.json', 'courses', 'course_enrollments', 'course_progress')
            ->inDownload('articles.json', 'kb_articles', 'kb_versions', 'kb_feedback', 'kb_sources')
            ->inDownload('other_networks.json', 'network_answers', 'fed_bluesky_answers')
            ->inDownload('notifications.json', 'member_notifications')
            ->inDownload('reports.json', 'reports')
            ->inDownload('activity.json', 'audit_log')
            ->inDownload('pages.json', 'pages', 'page_versions')
            ->inDownload('pictures', 'inline_images', 'page_pictures');

        $d->notInDownload(self::SECRET, 'password_reset_tokens', 'opening_tokens', 'mail_reply_tokens', 'fed_keys', 'users.password', 'users.legacy_password', 'users.remember_token', 'users.app_authentication_secret', 'users.app_authentication_recovery_codes')
            ->notInDownload('An email about their account that couldn’t leave yet: it’s gone within a day.', 'mail_owed')
            ->notInDownload('It is the download itself.', 'account_exports')
            ->notInDownload('The site’s own menus. That they put one live is in activity.json.', 'menu_versions')
            ->notInDownload('The staff’s own notes. The README says to ask the people who run the site.', 'member_notes')
            ->notInDownload('A spam sign that staff taught the site: it says nothing about them.', 'spam_signals')
            ->notInDownload('Two numbers that match the old forum with this one. What came over is in the other files.', 'import_map')
            ->notInDownload('The numbers of posts sent to other servers. The posts are in posts.json.', 'fed_notes')
            ->notInDownload('Someone from another server, who can’t sign in here: their own server has their account.', 'fed_remote_actors', 'users.fed_remote_actor_id')
            ->notInDownload('Only there once an account is erased.', 'erasures', 'users.anonymized_at', 'users.fed_bluesky_at')
            ->notInDownload('For the site’s own bookkeeping: it says nothing about them.', 'users.id', 'users.updated_at', 'users.email_problem_kind');
    }

    public static function write(ExportZip $zip, User $user): void
    {
        $id = (int) $user->id;
        self::profile($zip, $user);
        self::professional($zip, $id);
        $zip->rows('sign_ins.json', WayIn::sessions()->where('user_id', $id)->orderByDesc('last_activity')->get(['ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $s) => ['ip' => $s->ip_address, 'browser' => $s->user_agent, 'last_active' => date('c', (int) $s->last_activity)]));
        self::words($zip, $user);
        self::messages($zip, $id);
        self::people($zip, $user);
        self::places($zip, $id);
        $zip->rows('votes.json', self::votes($id));
        $zip->rows('reactions.json', self::reactions($id));
        $zip->rows('notifications.json', self::notifications($id));
        $zip->rows('reports.json', self::each(DB::table('reports')->where('reporter_id', $id), fn (object $r) => ['about' => $r->subject_type, 'number' => $r->subject_id, 'reason' => $r->reason, 'note' => $r->note, 'status' => $r->status, 'sent' => $r->created_at]));
        $articles = app(Download::class)->of($user);
        $articles !== [] && $zip->json('articles.json', $articles);
        $zip->json('other_networks.json', ['answers' => DB::table('network_answers')->where('user_id', $id)->orderBy('network')->get(['network', 'share', 'updated_at as since']),
            'sent' => app(BlueskyAnswers::class)->sentFor($user)]);
        $zip->rows('pages.json', self::pages($zip, $user));
        // What they did; the details can name other people.
        $zip->rows('activity.json', self::each(DB::table('audit_log')->where('actor_id', $id), fn (object $a) => ['did' => $a->action, 'to' => $a->subject_type, 'number' => $a->subject_id, 'when' => $a->created_at]));
    }

    private static function profile(ExportZip $zip, User $user): void
    {
        $id = (int) $user->id;
        $at = fn (string $column) => ($v = $user->getAttribute($column)) instanceof \DateTimeInterface ? $v->format('c') : $v;
        $sky = DB::table('fed_bluesky_accounts')->where('owner_id', $id)->first();
        $came = DB::table('import_invites')->where('user_id', $id)->first();
        $joining = DB::table('joining_answers')->where('user_id', $id)->first();
        $zip->json('profile.json', [
            'handle' => $user->handle, 'display_name' => $user->display_name, 'joined' => $at('created_at'),
            'email' => $user->email, 'email_confirmed' => $at('email_verified_at'), 'new_email_waiting' => $user->pending_email,
            'email_problem' => $user->email_problem === null ? null : ['what' => $user->email_problem, 'since' => $at('email_problem_at'), 'said' => $user->email_problem_said],
            'two_step_sign_in' => app(TwoFactor::class)->on($user),
            // Without the key itself: it lets nobody in, but it belongs to their device.
            'passkeys' => DB::table('passkeys')->where('user_id', $id)->orderBy('id')->get(['name', 'device', 'site as for', 'created_at as added', 'last_used_at as last_used'])->all(),
            'bio' => $user->bio, 'pronouns' => $user->pronouns, 'location' => $user->location, 'website' => $user->website, 'locale' => $user->locale,
            'time_zone' => $user->time_zone, 'time_zone_chosen_by_you' => $user->time_zone_fixed,
            'picture' => $zip->picture('public', $user->avatar_path, 'avatar'),
            'cover' => ['picture' => $zip->picture('public', $user->banner_path, 'cover'), 'position' => $user->banner_focus, 'color' => $user->cover_color],
            'followers' => $user->followers_count, 'following' => $user->following_count,
            'trust_level' => $user->trust_level, 'trust_level_fixed_by_staff' => $user->trust_locked,
            'roles' => DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->where('role_user.user_id', $id)->orderBy('roles.position')->get(['roles.name', 'role_user.created_at as since', 'role_user.expires_at as until']),
            'waiting_for_approval_since' => $at('awaiting_approval_at'),
            'let_in_before_opening' => $at('early_in_at'),
            'told_that_it_opened' => DB::table('opening_emails')->where('user_id', $id)->value('sent_at'),
            'answered_when_joining' => $joining === null ? null : ['on' => $joining->created_at, 'deletes_itself' => $joining->delete_at, 'not_asked_because' => $joining->spared, 'answers' => array_map(fn (array $a) => ['question' => $a['q'], 'answer' => $a['a']], Answers::decode($joining->answers))],
            'suspended' => $user->suspended_at === null ? null : ['since' => $at('suspended_at'), 'reason' => $user->suspended_reason],
            'signed_out_everywhere' => $at('signed_out_at'),
            'privacy' => [
                'messages_from' => $user->messages_from, 'shows_when_read' => $user->share_read_receipts, 'shows_when_typing' => $user->share_typing,
                'shows_online' => $user->show_online, 'online_to' => $user->online_to, 'last_seen' => $at('last_seen_at'),
            ],
            'notification_settings' => ['timing' => $user->notify_digest, 'types' => $user->notify_prefs, 'email_about_messages' => $user->notify_message_email, 'last_summary' => $at('last_digest_at')],
            'introductions_seen' => app(FirstLooks::class)->seen($user),
            'accepts_email_from' => DB::table('mail_senders')->where('user_id', $id)->orderBy('email')->pluck('email'),
            'came_from' => $came === null ? null : ['forum' => $came->source, 'invited' => $came->sent_at],
            'other_networks' => [
                'shares_public_posts' => $user->fed_share,
                'bluesky' => $sky === null ? null : ['asked' => $sky->asked_at, 'connected' => $sky->confirmed_at, 'address' => $sky->feed, 'followers' => $sky->followers, 'last_answer' => $sky->note],
                'servers_with_your_posts' => DB::table('fed_reached')->where('owner_type', 'user')->where('owner_id', $id)->pluck('inbox')->map(fn (string $url) => parse_url($url, PHP_URL_HOST))->unique()->sort()->values(),
            ],
        ]);
    }

    private static function professional(ExportZip $zip, int $id): void
    {
        $entries = DB::table('dossier_entries')->where('user_id', $id)->orderBy('kind')->orderBy('position')->get();
        $skills = DB::table('dossier_skills')->where('user_id', $id)->orderBy('position')->get(['name', 'category', 'level']);
        $about = DB::table('dossiers')->where('user_id', $id)->first();
        if ($about === null && $entries->isEmpty() && $skills->isEmpty()) {
            return;
        }
        $without = fn (object $row, string ...$columns) => array_diff_key((array) $row, array_flip($columns));
        $zip->json('professional_profile.json', [
            'profile' => $about === null ? null : $without($about, 'user_id'),
            // A date of which only the year is known is in it as that year.
            'entries' => $entries->map(fn (object $e) => [...$without($e, 'id', 'user_id', 'image_path', 'position', 'starts_year_only', 'ends_year_only'),
                ...($e->starts_year_only ? ['starts_on' => substr((string) $e->starts_on, 0, 4)] : []), ...($e->ends_year_only ? ['ends_on' => substr((string) $e->ends_on, 0, 4)] : []), 'picture' => $zip->picture('public', $e->image_path)]),
            'skills' => $skills,
        ]);
    }

    private static function words(ExportZip $zip, User $user): void
    {
        $id = (int) $user->id;
        $kept = fn (?string $networks) => array_values(array_filter(explode(',', (string) $networks)));
        $text = fn (?string $html) => $html === null ? null : ['html' => $html, 'text' => RichText::plain($html)];
        $zip->rows('posts.json', self::chunks(DB::table('posts')->where('user_id', $id), function (Collection $posts) use ($zip, $user, $text, $kept): iterable {
            $ids = $posts->pluck('id')->all();
            $images = DB::table('post_images')->whereIn('post_id', $ids)->orderBy('position')->get(['post_id', 'path'])->groupBy('post_id');
            $tags = DB::table('post_tag')->join('tags', 'tags.id', '=', 'post_tag.tag_id')->whereIn('post_id', $ids)->whereIn('tag_id', app(TagAccess::class)->visible($user)->keys()->all())->orderByDesc('is_primary')->get(['post_id', 'name'])->groupBy('post_id');
            $groups = array_column(self::named($user, 'group', $posts->pluck('group_id')->filter()->unique()), 'name', 'number');
            $polls = DB::table('polls')->whereIn('post_id', $ids)->get()->keyBy('post_id');
            $options = DB::table('poll_options')->whereIn('poll_id', $polls->pluck('id')->all())->orderBy('position')->get(['poll_id', 'text', 'votes_count'])->groupBy('poll_id');
            foreach ($posts as $p) {
                $poll = $polls->get($p->id);
                yield [
                    'id' => $p->id, 'kind' => $p->group_id === null ? 'discussion' : 'group post', 'group' => $groups[$p->group_id] ?? null, 'tags' => ($tags->get($p->id) ?? collect())->pluck('name'),
                    'title' => $p->title, 'body' => $text($p->body), 'created' => $p->created_at, 'edited' => $p->edited_at, 'sent_by_email' => (bool) $p->by_email, 'removed' => $p->hidden_at !== null, 'kept_from' => $kept($p->kept_from),
                    'poll' => $poll === null ? null : ['question' => $poll->question, 'ends' => $poll->ends_at, 'answers' => array_map(fn (object $o) => ['text' => $o->text, 'votes' => $o->votes_count], $options->get($poll->id)?->all() ?? [])],
                    'pictures' => ($images->get($p->id) ?? collect())->map(fn (object $i) => $zip->picture('local', $i->path))->filter()->values(),
                ];
            }
        }));
        $zip->rows('replies.json', self::each(DB::table('replies')->where('user_id', $id), fn (object $r) => [
            'id' => $r->id, 'in_post' => $r->post_id, 'reply_to' => $r->parent_id, 'body' => $text($r->body), 'created' => $r->created_at, 'edited' => $r->edited_at, 'sent_by_email' => (bool) $r->by_email, 'removed' => $r->hidden_at !== null, 'kept_from' => $kept($r->kept_from),
        ]));
        $zip->rows('waiting_emails.json', self::each(DB::table('mail_waiting')->where('user_id', $id), fn (object $w) => ['from' => $w->sender, 'title' => $w->title, 'body' => $text($w->body), 'in_post' => $w->post_id, 'sent' => $w->created_at]));
        foreach (DB::table('inline_images')->where('user_id', $id)->select(['id', 'path'])->lazyById(self::CHUNK) as $i) {
            $zip->picture('local', $i->path);
        }
    }

    private static function messages(ExportZip $zip, int $id): void
    {
        $zip->rows('messages.json', self::each(DB::table('messages')->where('user_id', $id), fn (object $m) => [
            'id' => $m->id, 'conversation' => $m->conversation_id, 'reply_to' => $m->reply_to_id, 'body' => $m->body, 'kind' => $m->kind, 'picture' => $zip->picture('local', $m->attachment_path), 'sent' => $m->created_at, 'edited' => $m->edited_at, 'deleted' => $m->deleted_at !== null,
        ]));
        $zip->rows('conversations.json', self::chunks(DB::table('conversation_participants')->where('user_id', $id), function (Collection $mine) use ($id): iterable {
            $ids = $mine->pluck('conversation_id')->all();
            $about = DB::table('conversations')->whereIn('id', $ids)->get()->keyBy('id');
            $with = DB::table('conversation_participants')->join('users', 'users.id', '=', 'conversation_participants.user_id')->whereIn('conversation_id', $ids)->where('users.id', '!=', $id)->get(['conversation_id', 'handle'])->groupBy('conversation_id');
            foreach ($mine as $p) {
                $c = $about->get($p->conversation_id);
                if ($p->state === Participant::LEFT) { // what it's called now, and who is in it, isn't theirs to know anymore
                    yield ['conversation' => $p->conversation_id, 'started_by_you' => (int) $c?->created_by === $id, 'state' => $p->state, 'muted' => (bool) $p->muted, 'joined' => $p->joined_at, 'left' => $p->left_at];

                    continue;
                }
                yield ['conversation' => $p->conversation_id, 'title' => $c?->title, 'started_by_you' => (int) $c?->created_by === $id, 'with' => ($with->get($p->conversation_id) ?? collect())->pluck('handle'), 'state' => $p->state, 'muted' => (bool) $p->muted, 'joined' => $p->joined_at, 'left' => $p->left_at];
            }
        }));
    }

    private static function people(ExportZip $zip, User $user): void
    {
        $id = (int) $user->id;
        $handles = fn (string $table, string $mine, string $theirs) => DB::table($table)->join('users', 'users.id', '=', $table.'.'.$theirs)->where($table.'.'.$mine, $id)->orderBy('users.handle')->pluck('users.handle');
        $muted = DB::table('member_mutes')->where('user_id', $id)->orderBy('id')->get(['kind', 'value'])->groupBy('kind')
            ->map(fn (Collection $rows, string $kind): array => in_array($kind, MuteTargets::KINDS, true) ? self::named($user, $kind, $rows->pluck('value')) : $rows->pluck('value')->all());
        $zip->json('follows.json', [
            'people' => $handles('follows', 'follower_id', 'followee_id'),
            'followers' => $handles('follows', 'followee_id', 'follower_id'),
            'followers_on_other_servers' => DB::table('fed_followers')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'fed_followers.remote_actor_id')->where('owner_type', 'user')->where('owner_id', $id)->pluck('fed_remote_actors.uri'),
            'tags' => self::named($user, 'tag', DB::table('tag_follows')->where('user_id', $id)->orderBy('tag_id')->pluck('tag_id')),
            'blocked' => $handles('user_blocks', 'blocker_id', 'blocked_id'),
            'muted' => $muted,
        ]);
        $c = app(Connections::class);
        $zip->json('connections.json', [
            'connections' => $c->people($user)->get()->map(fn (User $p) => ['member' => $p->handle, 'as' => $c->labels()->get((int) $p->getAttribute('connection_label'))?->nameFor($p->getAttribute('connection_subject') === null ? null : (int) $p->getAttribute('connection_subject'), (int) $p->id)])->values(),
            'asked' => User::query()->whereIn('id', $c->outgoing($user, 1000)->map(fn ($l) => $l->otherThan($id))->all() ?: [0])->pluck('handle'),
            'labels' => $c->memberLabels($user)->pluck('name'),
        ]);
    }

    /**
     * As their Muted page shows them: something closed to them now has its number and no name.
     *
     * @param  Collection<int, int|string>  $ids
     * @return list<array{number: int, name: string|null}>
     */
    private static function named(User $user, string $kind, Collection $ids): array
    {
        $out = [];
        foreach ($ids->map(fn ($id) => (int) $id)->chunk(self::CHUNK) as $some) {
            $seen = app(MuteTargets::class)->seenBy($user, $kind, array_values($some->all()));
            foreach ($some as $id) {
                $out[] = ['number' => $id, 'name' => ($of = $seen->get($id)) === null ? null : MuteTargets::name($of)];
            }
        }

        return $out;
    }

    private static function places(ExportZip $zip, int $id): void
    {
        $zip->json('groups.json', [
            'member_of' => DB::table('group_members')->join('groups', 'groups.id', '=', 'group_members.group_id')->where('group_members.user_id', $id)->orderBy('groups.name')->get(['groups.name', 'group_members.role', 'group_members.state', 'group_members.answer', 'group_members.created_at as since'])
                ->each(function (object $m): void {
                    $m->state = $m->state === GroupMember::BLOCKED ? 'kept out by the people who run the group' : $m->state;
                }),
            // An answer other people don't see stays between them and the group: whoever sent one reads only that it was sent.
            'invitations_to_you' => DB::table('group_invites')->join('groups', 'groups.id', '=', 'group_invites.group_id')->where('group_invites.user_id', $id)->orderBy('group_invites.id')
                ->get(['groups.name', 'group_invites.note', 'group_invites.answer', 'group_invites.answered_at', 'group_invites.created_at as sent', 'group_invites.ends_at as ends']),
            'invitations_you_sent' => DB::table('group_invites')->join('groups', 'groups.id', '=', 'group_invites.group_id')->join('users', 'users.id', '=', 'group_invites.user_id')->where('group_invites.invited_by', $id)->whereNull('group_invites.link_id')->orderBy('group_invites.id')
                ->get(['groups.name', 'users.handle as to', 'group_invites.note', 'group_invites.created_at as sent', 'group_invites.ends_at as ends']),
            'started' => DB::table('groups')->where('created_by', $id)->orderBy('id')->get(['name', 'tagline', 'about', 'rules', 'category', 'visibility', 'join_question', 'created_at as created']),
        ]);
        $done = DB::table('course_progress')->join('course_lessons', 'course_lessons.id', '=', 'course_progress.lesson_id')->where('course_progress.user_id', $id)
            ->get(['course_progress.course_id', 'course_lessons.title as lesson', 'course_progress.completed_at as completed', 'course_progress.watched_seconds'])->groupBy('course_id');
        $zip->json('courses.json', [
            'taking' => DB::table('course_enrollments')->join('courses', 'courses.id', '=', 'course_enrollments.course_id')->where('course_enrollments.user_id', $id)->orderBy('course_enrollments.id')
                ->get(['courses.id', 'courses.title', 'course_enrollments.source', 'course_enrollments.enrolled_at', 'course_enrollments.completed_at', 'course_enrollments.last_seen_at', 'course_enrollments.ended_at', 'course_enrollments.ended_reason'])
                ->map(fn (object $e) => ['course' => $e->title, 'how' => $e->source, 'started' => $e->enrolled_at, 'completed' => $e->completed_at, 'last_opened' => $e->last_seen_at, 'ended' => $e->ended_at, 'why_ended' => $e->ended_reason, 'lessons' => array_map(fn (object $l) => ['lesson' => $l->lesson, 'completed' => $l->completed, 'watched_seconds' => $l->watched_seconds], $done->get($e->id)?->all() ?? [])]),
            'made' => DB::table('courses')->where('created_by', $id)->orderBy('id')->get(['title', 'pitch', 'description', 'outcomes', 'status', 'created_at as created']),
        ]);
    }

    /**
     * Built pages they started, with the words. Others may have gone on with one since: what isn't public yet is only for who
     * may still build pages, or changed it last. Of somebody else's page only that they published, saved or changed it, and when.
     */
    private static function pages(ExportZip $zip, User $user): Generator
    {
        $id = (int) $user->id;
        $builds = app(AccessResolver::class)->can($user, 'pages.manage');
        $json = fn (?string $v): mixed => $v === null ? null : json_decode($v, true);
        yield from self::chunks(DB::table('pages')->where('created_by', $id), function (Collection $pages) use ($zip, $json, $id, $builds): iterable {
            $pictures = PagePicture::query()->whereIn('page_id', $pages->pluck('id')->all())->orderBy('id')->get()->groupBy('page_id');
            foreach ($pages as $p) {
                $all = $builds || (int) $p->updated_by === $id;
                $shown = $all ? null : Pictures::idsIn([$json($p->live), ['pic' => $p->share_picture]]);
                yield [
                    'page' => $p->title, 'address' => $p->kind === Page::HOME ? '/' : '/'.$p->slug, 'created' => $p->created_at,
                    'in_the_menu_as' => $p->menu_name, 'title_for_search_engines' => $p->search_title, 'description' => $p->description, 'shared_picture_shows' => $p->share_alt,
                    'live_since' => $p->published_at, 'goes_live' => $all ? $p->publish_at : null, 'comes_down' => $p->unpublish_at,
                    'draft' => $all ? $json($p->blocks) : null, 'published' => $json($p->live), 'chosen_for_later' => $all ? $json($p->waiting) : null,
                    // The largest of each. Who added a picture isn't kept, only which page it's for.
                    'pictures' => ($pictures->get($p->id) ?? collect())->filter(fn (PagePicture $i) => $shown === null || in_array($i->id, $shown, true))->map(fn (PagePicture $i) => $zip->picture('public', collect($i->files())->last()))->filter()->values(),
                ];
            }
        });
        foreach (DB::table('page_versions')->join('pages', 'pages.id', '=', 'page_versions.page_id')->where('page_versions.user_id', $id)
            ->select(['page_versions.id', 'pages.title', 'page_versions.draft', 'page_versions.created_at'])->lazyById(self::CHUNK, 'page_versions.id', 'id') as $v) {
            yield ['page' => $v->title, $v->draft ? 'you_saved_a_draft' : 'you_published' => $v->created_at];
        }
        yield from self::each(DB::table('pages')->where('updated_by', $id)->where(fn (Builder $q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $id)), fn (object $p) => ['page' => $p->title, 'you_changed_it_last' => $p->updated_at]);
    }

    private static function votes(int $id): Generator
    {
        yield from self::each(DB::table('votes')->where('user_id', $id), fn (object $v) => ['for' => $v->subject_type, 'number' => $v->subject_id, 'when' => $v->created_at]);
        foreach (DB::table('poll_votes')->join('polls', 'polls.id', '=', 'poll_votes.poll_id')->join('poll_options', 'poll_options.id', '=', 'poll_votes.option_id')->where('poll_votes.user_id', $id)
            ->select(['poll_votes.id', 'polls.post_id', 'poll_options.text', 'poll_votes.created_at'])->lazyById(self::CHUNK, 'poll_votes.id', 'id') as $v) {
            yield ['for' => 'poll', 'number' => $v->post_id, 'answer' => $v->text, 'when' => $v->created_at];
        }
    }

    private static function reactions(int $id): Generator
    {
        yield from self::each(DB::table('reactions')->where('user_id', $id), fn (object $r) => ['to' => $r->subject_type, 'number' => $r->subject_id, 'reaction' => $r->kind, 'big' => (bool) $r->big, 'on_the_words' => $r->words, 'when' => $r->created_at]);
        yield from self::each(DB::table('message_reactions')->where('user_id', $id), fn (object $r) => ['to' => 'message', 'number' => $r->message_id, 'reaction' => $r->emoji]);
    }

    private static function notifications(int $id): Generator
    {
        return self::chunks(DB::table('member_notifications')->where('user_id', $id), function (Collection $rows): iterable {
            $who = DB::table('users')->whereIn('id', $rows->pluck('actor_id')->filter()->unique()->all())->pluck('handle', 'id');
            foreach ($rows as $n) {
                yield ['about' => $n->kind] + (str_contains($n->kind, '.') ? ['which' => $n->detail] : []) + ['from' => $who->get($n->actor_id), 'people' => $n->count, 'in_post' => $n->post_id, 'reply' => $n->reply_id, 'when' => $n->created_at, 'read' => $n->read_at, 'emailed' => $n->emailed_at];
            }
        });
    }

    /** @param \Closure(object): array<string, mixed> $row */
    private static function each(Builder $query, \Closure $row): Generator
    {
        foreach ($query->lazyById(self::CHUNK) as $r) {
            yield $row($r);
        }
    }

    /** @param \Closure(Collection<int, \stdClass>): iterable<array<string, mixed>> $some */
    private static function chunks(Builder $query, \Closure $some): Generator
    {
        $after = 0;
        do {
            $rows = (clone $query)->where('id', '>', $after)->orderBy('id')->limit(self::CHUNK)->get();
            $after = (int) $rows->last()?->id;
            yield from $rows->isEmpty() ? [] : $some($rows);
        } while ($rows->count() === self::CHUNK);
    }
}
