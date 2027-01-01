<?php

namespace Forumwright\Privacy;

use Forumwright\Access\AuditLog;
use Forumwright\Federation\Bluesky;
use Forumwright\Federation\Deliver;
use Forumwright\Federation\Documents;
use Forumwright\Federation\Fed;
use Forumwright\Federation\Keys;
use Forumwright\Federation\SentNotes;
use Forumwright\Groups\GroupNews;
use Forumwright\Groups\Invites;
use Forumwright\Groups\Posting;
use Forumwright\Import\LegacyPasswords;
use Forumwright\Mail\Faces;
use Forumwright\Members\RetiredHandles;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Forumwright\Networks\Answers;
use Forumwright\Notifications\Notifier;
use Forumwright\Pages\PageMembers;
use Forumwright\Pages\Renderer;
use Forumwright\Reactions\Reactions;
use Forumwright\Settings\Settings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Forumwright's own answers: every table and users column, and what erasing an account does with it. The settings
 * page and the privacy page say the same in plain words (members.erase_*, legal/privacy): change them together.
 */
final class CoreData
{
    private const CHUNK = 200;

    /** How far emptyDeleted() is: "reply:120", "post:0", "done:0". */
    private const SWEEP = 'posts.deleted_emptied';

    /** What stays about someone who left only says that "Deleted member" did it. */
    private const EMPTIED = 'It points at the emptied account, which says nothing about who it was.';

    public static function declare(PersonalData $d): void
    {
        self::tables($d);
        self::account($d);
        // What's on other networks is marked to come back in the same moment: afterwards nothing says whose it was.
        $d->during(fn (User $u) => app(Answers::class)->forget($u));
        $d->during(RetiredHandles::retire(...))->during(self::counts(...))->during(self::ownership(...))->during(fn (User $u) => app(GroupNews::class)->forget($u))->during(self::loose(...));
        $d->during(fn (User $u) => PageMembers::forget((int) $u->id)); // a quote or a card with their name on it, on a built page
        $d->postsRemoved(fn () => app(Renderer::class)->forget()); // built pages show discussions: drawn again without these
        $d->files(self::files(...));
        $d->later('posts', self::removePosts(...));
        $d->later('conversations', self::removeUnreadable(...));
        $d->later('servers', self::tellServers(...));
        $d->later('key', self::forgetKey(...));
    }

    private static function tables(PersonalData $d): void
    {
        $delete = PersonalData::DELETE;
        $clear = PersonalData::CLEAR;
        $step = PersonalData::STEP;

        // Who they were, who they knew, and what they set.
        $d->table('account_exports', ['user_id' => $delete])
            ->table('dossiers', ['user_id' => $delete])
            ->table('dossier_entries', ['user_id' => $delete])
            ->table('dossier_skills', ['user_id' => $delete])
            ->table('follows', ['follower_id' => $delete, 'followee_id' => $delete])
            ->table('connections', ['user_id' => $delete, 'other_id' => $delete, 'requested_by' => $delete, 'subject_id' => $delete])
            ->table('member_labels', ['user_id' => $delete])
            ->table('member_mutes', ['user_id' => $delete])
            ->table('user_blocks', ['blocker_id' => $delete, 'blocked_id' => $delete])
            ->table('tag_follows', ['user_id' => $delete])
            ->table('role_user', ['user_id' => $delete, 'granted_by' => self::EMPTIED])
            ->table('group_members', ['user_id' => $delete, 'invited_by' => self::EMPTIED])
            ->table('group_invites', ['user_id' => $delete, 'invited_by' => 'What they sent and nobody had answered goes; a group’s link stays. '.self::EMPTIED])
            ->table('sessions', ['user_id' => $delete, 'ip_address' => 'Goes with the row.'])
            ->table('password_reset_tokens', ['email' => $step])
            ->table('opening_tokens', ['email' => $step])
            ->table('opening_emails', ['user_id' => $delete])
            ->table('joining_answers', ['user_id' => $delete])
            ->table('member_notifications', ['user_id' => $delete, 'actor_id' => 'In someone else’s list. '.self::EMPTIED, 'actors' => 'As actor_id: numbers only.'])
            ->table('import_invites', ['user_id' => $delete])
            ->table('passkeys', ['user_id' => $delete])
            ->table('mail_reply_tokens', ['user_id' => $delete])
            ->table('mail_owed', ['user_id' => $delete, 'address' => 'Goes with the row.'])
            ->table('mail_senders', ['user_id' => $delete, 'email' => 'Goes with the row.'])
            ->table('mail_waiting', ['user_id' => $delete, 'sender' => 'Goes with the row.'])
            ->table('course_enrollments', ['user_id' => $delete])
            ->table('course_progress', ['user_id' => $delete])
            ->table('kb_feedback', ['user_id' => $delete])
            ->table('message_reactions', ['user_id' => $delete])
            ->table('fed_bluesky_accounts', ['owner_id' => $delete])
            ->table('network_answers', ['user_id' => $delete])
            ->table('fed_followers', ['owner_id' => $step, 'remote_actor_id' => 'Someone on another server who follows them; for a member from another server, removed by a step.'])
            ->table('fed_reached', ['owner_id' => $step])
            ->table('fed_keys', ['owner_id' => $step])
            ->table('fed_notes', ['author_id' => $step])
            ->table('fed_bluesky_answers', ['author_id' => 'Emptied in the moment the account is erased. The answers are then taken back from Bluesky, a few at a time, and each row goes once the bridge says it did, or after 30 days.']);

        // Staff's notes about them go; the ones they wrote about others stay with those members.
        $d->table('member_notes', ['user_id' => $delete, 'author_id' => $clear]);

        // What they said, in places other people are still reading.
        $d->table('posts', ['user_id' => 'What they wrote stays without their name, or its words are removed: they choose.', 'edited_by' => self::EMPTIED])
            ->table('replies', ['user_id' => 'As posts.', 'edited_by' => self::EMPTIED])
            ->table('inline_images', ['user_id' => 'A picture stays or goes with the post it’s in; one never posted goes at once.'])
            ->table('messages', ['user_id' => 'A message belongs to the conversation, and the others in it still have it. Once nobody is left in it, all of it goes.'])
            ->table('conversations', ['created_by' => self::EMPTIED])
            ->table('conversation_participants', ['user_id' => 'So the others see who left ("Deleted member"). It holds no words.'])
            ->table('votes', ['user_id' => 'The score stays right. '.self::EMPTIED])
            ->table('reactions', ['user_id' => 'The count stays right. '.self::EMPTIED])
            ->table('poll_votes', ['user_id' => 'The result stays right. '.self::EMPTIED])
            ->table('groups', ['created_by' => self::EMPTIED])
            // Pages they built stay, without their name.
            ->table('pages', ['created_by' => $clear, 'updated_by' => $clear, 'editing_by' => $clear])
            ->table('page_versions', ['user_id' => $clear])
            ->table('menu_versions', ['by_id' => $clear])
            ->table('courses', ['created_by' => 'The people taking the course keep it, and it needs someone to ask its questions as. '.self::EMPTIED])
            ->table('kb_articles', ['user_id' => 'The article belongs to the site. '.self::EMPTIED, 'draft_by' => self::EMPTIED])
            ->table('kb_versions', ['user_id' => self::EMPTIED])
            ->table('kb_sources', ['user_id' => 'Whose words an article came from: when they choose to have their posts removed, the article leaves view and this row goes (Knowledge\\Sources). Otherwise: '.self::EMPTIED]);

        // Keeping the place safe and accountable.
        $d->table('reports', [
            'reporter_id' => $clear,
            'subject_user_id' => 'What moderators decided stays on record; what was written about them goes. '.self::EMPTIED,
            'resolved_by' => self::EMPTIED,
        ])
            ->table('audit_log', ['actor_id' => 'Who did what as staff stays on record. '.self::EMPTIED, 'about_id' => 'That something was decided about them stays; what staff wrote in their own words goes. '.self::EMPTIED])
            ->table('spam_signals', ['learned_from' => $clear])
            ->table('import_map', ['target_id' => 'So importing the old forum again can’t bring them back. Two numbers, no name.'])
            ->table('fed_remote_actors', ['user_id' => 'Someone from another server: their name, address and picture go; the row stays so their server’s next message can’t make them a member again.', 'handle' => $step])
            ->table('erasures', ['user_id' => 'When the account was erased, to be able to show it was.', 'asked_by' => 'Themselves, staff or their own server: not who.']);

        $d->notAbout('Set up by the people who run the site.', 'settings', 'roles', 'role_permissions', 'tags', 'kb_sections', 'prefixes', 'connection_labels', 'migrations')
            ->notAbout('Deleted groups: a number, a fingerprint of the address, and whether everyone could read it.', 'gone_groups')
            ->notAbout('Fingerprints of the handles of erased accounts, so nobody else gets one. They can’t be read back.', 'retired_handles')
            ->notAbout('Part of a post, and stays or goes with it.', 'post_images', 'post_tag', 'polls', 'poll_options', 'fed_bluesky_posts', 'fed_likes')
            ->notAbout('A picture on a built page, and belongs to it.', 'page_pictures')
            ->notAbout('Part of a course, and belongs to it.', 'course_modules', 'course_lessons', 'course_files')
            ->notAbout('A web page someone linked to, saved once for everyone.', 'link_previews')
            ->notAbout('Counts per day, and fingerprints of emails already handled.', 'mail_days', 'mail_received')
            ->notAbout('Work in progress and short-lived copies, gone within minutes or hours.', 'cache', 'cache_locks', 'jobs', 'job_batches')
            ->notAbout('Work that failed. What mentions the member is removed when they’re erased.', 'failed_jobs');
    }

    private static function account(PersonalData $d): void
    {
        $d->user([
            'id' => 'What they wrote needs an author: this number, and nothing about them.',
            'created_at' => 'When the row was made.',
            'updated_at' => 'When the row last changed.',
            'handle' => [fn (User $u) => 'deleted_'.$u->id],
            'display_name' => [fn () => __('forumwright::members.deleted_member')],
            'email' => [fn (User $u) => 'deleted+'.$u->id.'@invalid.invalid'],
            'email_verified_at' => [null],
            'pending_email' => [null],
            'email_problem' => [null],
            'email_problem_kind' => [null],
            'email_problem_said' => [null],
            'email_problem_at' => [null],
            'password' => [fn (User $u) => $u->fed_remote_actor_id === null ? Str::random(64) : LegacyPasswords::nobodys()], // from another network: they never had one, and thousands can go in one night
            'legacy_password' => [null],
            'remember_token' => [null],
            'app_authentication_secret' => [null],
            'app_authentication_recovery_codes' => [null],
            'avatar_path' => [null],
            'banner_path' => [null],
            'banner_focus' => [50],
            'cover_color' => [null],
            'bio' => [null],
            'pronouns' => [null],
            'location' => [null],
            'website' => [null],
            'locale' => [null],
            'time_zone' => [null],
            'time_zone_fixed' => [false],
            'followers_count' => [0],
            'following_count' => [0],
            'trust_level' => [0],
            'trust_locked' => [false],
            'awaiting_approval_at' => [null],
            'early_in_at' => [null],
            'suspended_at' => [null],
            'suspended_reason' => [null],
            'signed_out_at' => [null],
            'messages_from' => ['nobody'],
            'share_read_receipts' => [false],
            'share_typing' => [false],
            'show_online' => [false],
            'online_to' => ['nobody'],
            'last_seen_at' => [null],
            'notify_message_email' => [false],
            'notify_digest' => ['off'],
            'notify_prefs' => [null],
            'first_looks' => [null],
            'last_digest_at' => [null],
            'fed_share' => [false],
            'fed_bluesky_at' => 'Tells the Bluesky bridge to delete its copies too; cleared as soon as it has been asked.',
            'fed_remote_actor_id' => 'Only for someone from another server: see fed_remote_actors.',
            'anonymized_at' => [fn () => now()],
        ]);
    }

    /** Totals other people see, put right before the rows go. */
    private static function counts(User $user): void
    {
        $id = (int) $user->id;
        app(Invites::class)->senderLeft($id);
        self::less('groups', 'members_count', DB::table('group_members')->where('user_id', $id)->where('state', 'active')->pluck('group_id')->all());
        self::less('courses', 'students_count', DB::table('course_enrollments')->where('user_id', $id)->whereNull('ended_at')->pluck('course_id')->all());
        // The people they followed have one follower less; their followers follow one person less.
        self::less('users', 'followers_count', DB::table('follows')->where('follower_id', $id)->pluck('followee_id')->all());
        self::less('users', 'following_count', DB::table('follows')->where('followee_id', $id)->pluck('follower_id')->all());
    }

    /** @param array<int, int|string> $ids */
    private static function less(string $table, string $column, array $ids): void
    {
        $c = DB::connection()->getQueryGrammar()->wrap($column);
        foreach (array_chunk($ids, 1000) as $some) {
            DB::table($table)->whereIn('id', $some)->update([$column => DB::raw("CASE WHEN {$c} > 0 THEN {$c} - 1 ELSE 0 END")]);
        }
    }

    /** A group whose only owner leaves goes to its longest-serving moderator; without one, the site's staff look after it. */
    private static function ownership(User $user): void
    {
        $owned = DB::table('group_members')->where('user_id', $user->id)->where('role', GroupMember::OWNER)->where('state', 'active')->pluck('group_id');
        foreach ($owned as $group) {
            $others = fn (string $role): Builder => DB::table('group_members')->where('group_id', $group)->where('user_id', '!=', $user->id)->where('state', 'active')->where('role', $role);
            if (! $others(GroupMember::OWNER)->exists() && ($next = $others(GroupMember::MODERATOR)->orderBy('created_at')->orderBy('id')->first(['id', 'user_id'])) !== null) {
                DB::table('group_members')->where('id', $next->id)->update(['role' => GroupMember::OWNER]);
                $course = DB::table('groups')->where('id', $group)->value('course_id');
                $course === null ? app(Notifier::class)->ownsGroup((int) $next->user_id, (int) $group) : app(Notifier::class)->tell((int) $next->user_id, 'course', $course.':own');
            }
        }
    }

    /** The traces that aren't a column holding their number: their address, their @handle, what was said about them. */
    private static function loose(User $user): void
    {
        DB::table('password_reset_tokens')->whereIn('email', array_filter([$user->email, $user->pending_email]))->delete();
        DB::table('opening_tokens')->where('email', $user->email)->delete();
        DB::table('member_mutes')->where('kind', 'person')->where('value', (string) $user->id)->delete();
        DB::table('reports')->where('reporter_id', $user->id)->update(['note' => null]);
        self::moderatorNotes($user);
        DB::table('audit_log')->where('subject_type', 'user')->where('subject_id', $user->id)->update(['details' => null]);
        // Before this version these were logged with the other member's @handle.
        DB::table('audit_log')->whereIn('action', ['member.connection_set', 'member.connection_remove'])
            ->where('details', 'like', '%'.self::like((string) json_encode($user->handle, JSON_UNESCAPED_UNICODE)).'%')->update(['details' => null]);
        foreach (array_filter([$user->email, $user->pending_email]) as $email) {
            DB::table('failed_jobs')->where('payload', 'like', '%'.self::like(str_replace('/', '\\/', $email)).'%')->delete();
        }
        if ($user->fed_remote_actor_id !== null) {
            DB::table('fed_remote_actors')->where('id', $user->fed_remote_actor_id)->update(['name' => null, 'handle' => null, 'icon_url' => null, 'profile_url' => null, 'approved_at' => null]);
            DB::table('fed_followers')->where('remote_actor_id', $user->fed_remote_actor_id)->delete(); // who they followed here
        }
    }

    /** What was decided stays ("removed: spam"); what people wrote about them in their own words goes. */
    private static function moderatorNotes(User $user): void
    {
        foreach (DB::table('reports')->where('subject_user_id', $user->id)->where(fn ($q) => $q->whereNotNull('note')->orWhereNotNull('resolution'))->get(['id', 'status', 'resolution']) as $r) {
            // "remove: spam - what they wrote", or "Message deleted: what they wrote".
            $said = preg_match('/^(keep|remove|spam): \w+/', (string) $r->resolution, $m) === 1 ? $m[0] : ($r->resolution === null ? null : Str::before($r->resolution, ':'));
            DB::table('reports')->where('id', $r->id)->update(['note' => null, 'resolution' => $said]);
        }
        // Each line says whom it's about, also when what they wrote is long gone.
        AuditLog::forgetWords(DB::table('audit_log')->where('about_id', $user->id));
        self::forgetWhyHidden([(int) $user->id]);
    }

    /**
     * Why a moderator hid something, in their own words, is kept on the post or reply itself too.
     *
     * @param  list<int>|Builder  $authors
     */
    public static function forgetWhyHidden(array|Builder $authors): void
    {
        $ours = [...Posting::OWN_REASONS, 'hidden on the old forum', __('forumwright::groups.hidden_default'), ...array_map(fn (string $reason) => 'removed: '.$reason, ModQueue::REASONS)];
        foreach (['posts', 'replies'] as $table) {
            DB::table($table)->whereIn('user_id', $authors)->whereNotNull('hidden_reason')->whereNotIn('hidden_reason', $ours)->update(['hidden_reason' => __('forumwright::groups.hidden_default')]);
        }
    }

    private static function like(string $text): string
    {
        return addcslashes($text, '\\%_');
    }

    /** @return iterable<array{string, string}> */
    private static function files(User $user): iterable
    {
        foreach (array_filter([$user->avatar_path, $user->banner_path]) as $path) {
            yield ['public', (string) $path];
        }
        if ($user->avatar_path !== null) {
            yield ['local', Faces::kept($user->avatar_path)];
        }
        foreach (DB::table('dossier_entries')->where('user_id', $user->id)->whereNotNull('image_path')->pluck('image_path') as $path) {
            yield ['public', (string) $path];
        }
        foreach (DB::table('account_exports')->where('user_id', $user->id)->whereNotNull('path')->pluck('path') as $path) {
            yield ['local', (string) $path];
        }
        $unposted = DB::table('inline_images')->where('user_id', $user->id)->whereNull('post_id')->whereNull('article_id');
        foreach ((clone $unposted)->pluck('path') as $path) {
            yield ['local', (string) $path];
        }
        $unposted->delete();
    }

    /**
     * Hidden from view the moment the account is erased (a tombstone keeps the thread readable), then emptied here:
     * words, title, pictures, poll, and what others marked in the words.
     */
    public static function removePosts(int $userId, float $until): bool
    {
        if (! DB::table('erasures')->where('user_id', $userId)->where('with_posts', true)->exists()) {
            return true;
        }
        foreach (['reply' => 'replies', 'post' => 'posts'] as $type => $table) {
            $after = 0; // on from the last batch, not from the start again
            do {
                if (microtime(true) >= $until) {
                    return false;
                }
                $ids = self::notEmpty(DB::table($table)->where('user_id', $userId), $type, $after);
                if ($ids === []) {
                    break;
                }
                $after = end($ids);
                self::emptyPosts($type, $ids);
            } while (true);
        }

        return true;
    }

    /**
     * What members deleted before deleting took the title and the pictures too: once through the site, a batch at a time
     * from the cron. How far it is, is in the settings; at the end nothing looks any more.
     */
    public static function emptyDeleted(float $until): void
    {
        $settings = app(Settings::class);
        [$type, $after] = explode(':', (string) $settings->get(self::SWEEP, 'reply:0')) + [1 => '0'];
        while ($type !== 'done' && microtime(true) < $until) {
            $ids = self::notEmpty(DB::table($type === 'post' ? 'posts' : 'replies')->where('hidden_reason', 'deleted by author')->where('body', ''), $type, (int) $after); // deleting always took the words: with words it's something else
            if ($ids !== []) {
                self::emptyPosts($type, $ids);
            }
            [$type, $after] = $ids !== [] ? [$type, end($ids)] : [$type === 'reply' ? 'post' : 'done', 0];
            $settings->set(self::SWEEP, $type.':'.$after);
        }
    }

    public static function deletedLeft(): bool
    {
        return ! str_starts_with((string) app(Settings::class)->get(self::SWEEP, ''), 'done');
    }

    /** @return list<int> the next of these that still have something of what was in them */
    private static function notEmpty(Builder $rows, string $type, int $after): array
    {
        $table = $type === 'post' ? 'posts' : 'replies';

        return $rows->where($table.'.id', '>', $after)->where(function (Builder $q) use ($table, $type) {
            $q->where($table.'.body', '!=', '')->orWhere($table.'.search_text', '!=', '')
                ->orWhereExists(fn (Builder $e) => $e->from('inline_images')->selectRaw('1')->whereColumn('inline_images.'.$type.'_id', $table.'.id')->when($type === 'post', fn (Builder $w) => $w->whereNull('reply_id')));
            if ($type === 'post') {
                $q->orWhere(fn (Builder $t) => $t->whereNotNull('title')->where('title', '!=', Post::DELETED))
                    ->orWhereExists(fn (Builder $e) => $e->from('post_images')->selectRaw('1')->whereColumn('post_images.post_id', 'posts.id'))
                    ->orWhereExists(fn (Builder $e) => $e->from('polls')->selectRaw('1')->whereColumn('polls.post_id', 'posts.id'));
            }
        })->orderBy('id')->limit(self::CHUNK)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Everything that was in them goes: words, title, pictures with their files, poll, reactions, what search reads.
     * They stay as a tombstone, so the answers of others keep their place.
     *
     * @param  list<int>  $ids
     */
    public static function emptyPosts(string $type, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        // Files first: if this stops halfway, the rows still say which are left.
        $inline = DB::table('inline_images')->whereIn($type.'_id', $ids)->when($type === 'post', fn (Builder $q) => $q->whereNull('reply_id'));
        $paths = $inline->pluck('path');
        if ($type === 'post') {
            $paths = $paths->merge(DB::table('post_images')->whereIn('post_id', $ids)->pluck('path'));
        }
        if ($paths->isNotEmpty()) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($paths->all())); // inside a bigger change: once that has gone through
        }
        DB::transaction(function () use ($type, $ids, $inline) {
            $inline->delete();
            if ($type === 'post') {
                DB::table('post_images')->whereIn('post_id', $ids)->delete();
                DB::table('polls')->whereIn('post_id', $ids)->delete(); // its options and votes go with it
                DB::table('posts')->whereIn('id', $ids)->whereNotNull('title')->update(['title' => Post::DELETED]);
            }
            app(Reactions::class)->forget($type, $ids);
            DB::table($type === 'post' ? 'posts' : 'replies')->whereIn('id', $ids)->update(['body' => '', 'search_text' => null, 'reaction_counts' => null] + ($type === 'post' ? ['has_poll' => false] : []));
        });
        app(PersonalData::class)->tellPostsRemoved($type, $ids);
    }

    /** Taken out of view at once, in one go each: what the member asked for shows the moment they're gone. */
    public static function hidePosts(int $userId): void
    {
        foreach (['posts', 'replies'] as $table) {
            DB::table($table)->where('user_id', $userId)
                ->where(fn (Builder $q) => $q->whereNull('hidden_at')->orWhere('hidden_reason', ModQueue::HELD)) // one waiting for a moderator won't come up later
                ->update(['hidden_at' => now(), 'hidden_reason' => 'deleted by author'] + ($table === 'posts' ? ['held_at' => null] : []));
        }
    }

    /** Conversations nobody can open any more, because everyone in them is erased. */
    public static function removeUnreadable(int $userId, float $until): bool
    {
        do {
            $ids = DB::table('conversation_participants')->where('user_id', $userId)
                ->whereNotExists(fn (Builder $q) => $q->from('conversation_participants', 'others')->selectRaw('1')->join('users', 'users.id', '=', 'others.user_id')
                    ->whereColumn('others.conversation_id', 'conversation_participants.conversation_id')->whereNull('users.anonymized_at'))
                ->limit(self::CHUNK)->pluck('conversation_id')->all();
            if ($ids === []) {
                return true;
            }
            $files = DB::table('messages')->whereIn('conversation_id', $ids)->whereNotNull('attachment_path')->pluck('attachment_path');
            foreach ($files->chunk(500) as $some) {
                Storage::disk('local')->delete($some->values()->all());
            }
            DB::table('conversations')->whereIn('id', $ids)->delete(); // the messages go with it
        } while (microtime(true) < $until);

        return false;
    }

    /**
     * Other servers are asked to delete their copies one by one in the background (RecallPosts). Once that's done they're
     * told the account itself is gone, which makes most of them clear whatever they still have, and the Bluesky bridge is
     * told to stop. Then the list of servers goes.
     */
    public static function tellServers(int $userId, float $until): bool
    {
        if (DB::table('fed_notes')->where('author_id', $userId)->exists()) {
            return false;
        }
        $fed = app(Fed::class);
        $bluesky = app(Bluesky::class);
        $bridged = DB::table('users')->where('id', $userId)->whereNotNull('fed_bluesky_at')->exists();
        $bridge = $bridged ? $bluesky->inbox() : null;
        $inboxes = array_values(array_unique(array_filter([...app(SentNotes::class)->inboxes('user', $userId), $bridge])));
        if ($fed->enabled() && $inboxes !== []) {
            app(Keys::class)->keepFor('user', $userId); // they may have to look it up to believe us
            foreach (array_chunk($inboxes, 50) as $some) {
                Deliver::dispatch(['user', $userId], $some, app(Documents::class)->deleteAccount($userId));
            }
            if ($bridge !== null) {
                $bluesky->stop($userId, $bridge);
            }
        }
        foreach (['fed_followers', 'fed_reached'] as $table) {
            DB::table($table)->where('owner_type', 'user')->where('owner_id', $userId)->delete();
        }
        if ($bridged) {
            DB::table('users')->where('id', $userId)->update(['fed_bluesky_at' => null]);
        }

        return true;
    }

    /** The key they signed with, once no server may still be checking a Delete (a day). */
    public static function forgetKey(int $userId, float $until): bool
    {
        if (DB::table('fed_notes')->where('author_id', $userId)->exists() || app(Keys::class)->needed('user', $userId)) {
            return false;
        }
        DB::table('fed_keys')->where('owner_type', 'user')->where('owner_id', $userId)->delete();

        return true;
    }
}
