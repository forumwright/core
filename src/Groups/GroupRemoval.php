<?php

namespace Forumwright\Groups;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Courses\Courses;
use Forumwright\Federation\Deliver;
use Forumwright\Federation\Documents;
use Forumwright\Federation\Fed;
use Forumwright\Federation\Keys;
use Forumwright\Federation\RecallPosts;
use Forumwright\Federation\SentNotes;
use Forumwright\Knowledge\Sources;
use Forumwright\Models\Course;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\Pages\Renderer;
use Forumwright\Privacy\PersonalData;
use Forumwright\Reactions\Reactions;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Deleting a group. It's gone for everyone at once: marked, private, without members and without its address, so every
 * way in says no. Its posts, replies and pictures follow in the background, a batch at a time, and the row goes last.
 * Which are left is read from the posts themselves, so a run that was killed carries on where it was.
 */
final class GroupRemoval
{
    private const BATCH = 200;

    /** The most seconds one run takes: on shared hosting the cron line does everything. */
    private const SECONDS = 40;

    /** Notifications that name a group by its number, alone or before a colon. What became of somebody's money (group_payment) stays with them. */
    private const KINDS = ['group_owner', GroupNews::KIND, Invites::KIND];

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly GroupAccess $groups,
        private readonly JoinGates $gates,
        private readonly Courses $courses,
        private readonly Reactions $reactions,
        private readonly Settings $settings,
        private readonly AccessResolver $access,
        private readonly AuditLog $log,
    ) {}

    /**
     * What deleting it means, for whoever is about to.
     *
     * @return array{members: int, posts: int, replies: int, running: int, paying: int}
     */
    public function outlook(Group $group): array
    {
        $posts = $this->db->table('posts')->where('group_id', $group->id);

        return ['members' => $group->members_count, 'posts' => (clone $posts)->count(), 'replies' => (int) $posts->sum('replies_count')] + $this->gates->payers($group);
    }

    /**
     * The courses somebody would lose with it: those that open through this group and are out, or have students who are in
     * through it. It can't go while there are any.
     *
     * @return list<array{title: ?string, url: ?string}> without title and address where this person may not see it
     */
    public function inTheWay(?User $me, Group $group): array
    {
        return array_values(Course::query()->where('access_group_id', $group->id)
            ->where(fn (Builder $q) => $q->where('status', Course::PUBLISHED)
                ->orWhereIn('id', $this->db->table('course_enrollments')->select('course_id')->where('source', 'group')->whereNull('ended_at')))
            ->orderBy('title')->limit(20)->get()->map(fn (Course $c): array => $me !== null && $this->courses->canSee($me, $c)
                ? ['title' => $c->title, 'url' => $c->url()] : ['title' => null, 'url' => null])->all());
    }

    /**
     * What's sold and gives this group: somebody would pay for something that's gone. It can't go while there is any.
     *
     * @return list<array{title: ?string, url: ?string}> without title and address where this person may not see it
     */
    public function sold(?User $me, Group $group): array
    {
        return $this->gates->sells($group, $me);
    }

    public function mayDelete(?User $me, Group $group): bool
    {
        return $group->course_id === null && $this->groups->canManage($me, $group);
    }

    public function delete(User $me, Group $group): void
    {
        $this->db->transaction(function () use ($me, $group): void {
            $g = Group::query()->lockForUpdate()->findOrFail($group->id); // whoever joins or posts right now waits for this
            $this->groups->flush();
            if (! $this->mayDelete($me, $g)) {
                throw new AuthorizationException;
            }
            if ($this->inTheWay($me, $g) !== []) {
                throw ValidationException::withMessages(['name' => __('forumwright::groups.delete_course_now')]);
            }
            if ($this->gates->sells($g, $me) !== []) {
                throw ValidationException::withMessages(['name' => __('forumwright::groups.delete_sold_now')]);
            }
            $n = $this->outlook($g);
            $this->gates->deleting($g); // the money first: it needs the group as it was
            GoneGroups::note($g);
            $this->log->record($me, 'group.delete', 'group', $g->id, ['name' => $g->name, 'members' => $n['members'], 'posts' => $n['posts'], 'replies' => $n['replies']] + ($n['paying'] > 0 ? ['paying' => $n['paying']] : []));
            $this->db->table('reports')->where('subject_type', 'invite')->whereIn('subject_id', $this->db->table('group_invites')->select('id')->where('group_id', $g->id))->delete();
            foreach (['group_members', 'group_invites'] as $table) {
                $this->db->table($table)->where('group_id', $g->id)->delete();
            }
            $this->db->table('role_permissions')->where('scope', 'group')->where('scope_id', $g->id)->delete();
            Course::query()->where('access_group_id', $g->id)->update(['access_group_id' => null]); // drafts nobody is in
            $g->forceFill([
                'deleting_at' => now(), 'visibility' => Group::PRIVATE, 'slug' => 'gone-'.Str::lower(Str::random(20)), 'members_count' => 0,
                'join_question' => null, 'members_invite' => false,
            ])->save();
        }, 3);
        $this->groups->flush();
        $this->access->changed();
        if ((int) $this->settings->get('groups.featured', 0) === $group->id) {
            $this->settings->set('groups.featured', 0);
        }
        RecallPosts::soon();
        app(Renderer::class)->forget();
    }

    /** From the cron line. */
    public function run(): void
    {
        $until = microtime(true) + self::SECONDS;
        foreach (self::unfinished()->orderBy('id')->get() as $group) {
            try {
                while (microtime(true) < $until && $this->step($group));
            } catch (Throwable $e) {
                report($e); // the others still get their turn, and this one is tried again
            }
        }
        $this->oldKeys();
    }

    /** @return Builder<Group> on their way out */
    public static function unfinished(): Builder
    {
        return Group::query()->withoutGlobalScope(Group::GOING)->whereNotNull('deleting_at');
    }

    /** What the cron line looks at: one on its way out, or the key of one that's gone. */
    public static function hasWork(): bool
    {
        return self::unfinished()->exists() || self::keys()->exists();
    }

    /** One batch. False when nothing is left to do now. */
    private function step(Group $group): bool
    {
        return $this->words($group) || $this->rest($group);
    }

    /** Its posts, the oldest first, each after its replies. Files go before the rows that name them, so stopping halfway loses none. */
    private function words(Group $group): bool
    {
        $posts = $this->db->table('posts')->where('group_id', $group->id)->orderBy('id')->limit(50)->pluck('id')->all();
        if ($posts === []) {
            return false;
        }
        $replies = $this->db->table('replies')->whereIn('post_id', $posts)->orderByDesc('id')->limit(self::BATCH)->pluck('id')->all(); // the newest first: those are the ones below others
        [$type, $ids, $table] = $replies !== [] ? ['reply', $replies, 'replies'] : ['post', $posts, 'posts'];
        $ids = array_map(intval(...), $ids);
        $files = $this->db->table('inline_images')->whereIn($type.'_id', $ids)->pluck('path');
        if ($type === 'post') {
            $files = $files->merge($this->db->table('post_images')->whereIn('post_id', $ids)->pluck('path'));
        }
        Storage::disk('local')->delete($files->all());
        $this->db->transaction(function () use ($type, $ids, $table): void {
            foreach (['votes', 'reports'] as $about) {
                $this->db->table($about)->where('subject_type', $type)->whereIn('subject_id', $ids)->delete();
            }
            $this->reactions->forget($type, $ids);
            app(PersonalData::class)->tellPostsRemoved($type, $ids); // whoever keeps a copy of their words: search, say
            if ($type === 'reply') {
                $this->db->table('posts')->whereIn('solved_reply_id', $ids)->update(['solved_reply_id' => null]);
            }
            $this->db->table($table)->whereIn('id', $ids)->delete();
        });

        return true;
    }

    /** Empty: what still names it goes, other servers hear of it, and then the row itself. */
    private function rest(Group $group): bool
    {
        if (! $this->tellServers($group)) {
            RecallPosts::soon();

            return false; // they're still being asked to delete its posts: the next minute looks again
        }
        if ($group->banner_path !== null) {
            Storage::disk('public')->delete($group->banner_path);
        }
        $this->db->transaction(function () use ($group): void {
            $this->db->table('member_notifications')->whereIn('kind', self::KINDS)
                ->where(fn (Rows $q) => $q->where('detail', (string) $group->id)->orWhere('detail', 'like', $group->id.':%'))->delete();
            $this->db->table('member_mutes')->where('kind', 'group')->where('value', (string) $group->id)->delete();
            $group->delete();
        });
        app(Sources::class)->purged(); // an article made from a post in it

        return false;
    }

    /** First each post comes back from other servers (RecallPosts), then they hear that the group itself is gone. */
    private function tellServers(Group $group): bool
    {
        $fed = app(Fed::class);
        if ($fed->enabled()) {
            if ($this->db->table('fed_notes')->where('group_id', $group->id)->exists()) {
                return false;
            }
            $inboxes = array_values(array_unique(app(SentNotes::class)->inboxes('group', $group->id)));
            if ($inboxes !== []) {
                app(Keys::class)->keepFor('group', $group->id); // they may have to look it up to believe us
                foreach (array_chunk($inboxes, 50) as $some) {
                    Deliver::dispatch(['group', $group->id], $some, app(Documents::class)->deleteGroup($group->id));
                }
            }
        }
        foreach (['fed_followers', 'fed_reached'] as $table) {
            $this->db->table($table)->where('owner_type', 'group')->where('owner_id', $group->id)->delete();
        }

        return true;
    }

    /** The keys groups signed with, once no server may still be checking a Delete (a day). */
    private function oldKeys(): void
    {
        $ids = self::keys()->limit(500)->pluck('fed_keys.id')->all();
        if ($ids !== []) {
            $this->db->table('fed_keys')->whereIn('id', $ids)->delete();
        }
    }

    private static function keys(): Rows
    {
        return DB::table('fed_keys')->where('owner_type', 'group')
            ->whereIn('owner_id', DB::table('gone_groups')->select('group_id'))
            ->whereNotIn('owner_id', self::unfinished()->select('id'))
            ->where(fn (Rows $q) => $q->whereNull('needed_until')->orWhere('needed_until', '<', now()));
    }
}
