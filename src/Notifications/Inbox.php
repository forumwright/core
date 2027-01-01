<?php

namespace Forumwright\Notifications;

use Forumwright\Forum\PostAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\GroupNews;
use Forumwright\Groups\Invites;
use Forumwright\Knowledge\Sources;
use Forumwright\Mail\Faces;
use Forumwright\Models\Course;
use Forumwright\Models\Group;
use Forumwright\Models\GroupInvite;
use Forumwright\Models\GroupMember;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Forumwright\Reactions\Reactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * A member's notifications ready to show (the page, the email digest): who, what, where it leads.
 * What an extension's says comes from the extension (Lines).
 * A query each for the notifications, the people in them, and the posts and groups they're about, however many rows.
 */
final class Inbox
{
    public function __construct(private readonly PostAccess $access, private readonly FromExtensions $extensions, private readonly GroupAccess $groups) {}

    /**
     * One member's notifications, as they read them now: a post that has closed to them since is just "a post".
     *
     * @param  Collection<int, MemberNotification>  $rows
     * @return list<array{row: MemberNotification, text: string, html: string, url: string, actor: ?User, unread: bool, reaction: ?string, sign: string, line?: array{subject: string, heading: string, more: list<string>, button: string, wide: ?string, picture: ?string}, look?: array{color: string, icon: string, picture: ?string}}> line and look: an extension's
     */
    public function present(User $user, Collection $rows): array
    {
        $ids = $rows->flatMap(fn (MemberNotification $n) => (array) ($n->actors ?? []))->unique()->values()->all();
        $people = $ids === [] ? collect() : User::query()->whereIn('id', $ids)->get(Faces::COLUMNS)->keyBy('id');
        $theirs = $rows->filter(fn (MemberNotification $n) => str_contains($n->kind, '.'));
        $spoken = $theirs->isEmpty() ? [] : $this->extensions->say($user, $theirs, $theirs->mapWithKeys(function (MemberNotification $n) use ($people): array {
            $who = self::who($n, $people);

            return [$n->id => ['by' => $who->first(), 'names' => (array) ($n->actors ?? []) === [] ? '' : self::names($n, $who)]];
        })->all());
        $postIds = $rows->pluck('post_id')->filter()->unique()->values()->all();
        $posts = $this->access->known($user, $postIds);

        $groupIds = $rows->filter(fn (MemberNotification $n) => in_array($n->kind, ['group_owner', 'group_payment', GroupNews::KIND], true) || self::given($n, 'group'))->map(fn (MemberNotification $n) => (int) $n->detail)->all();
        $groups = $groupIds === [] ? collect() : Group::query()->whereIn('id', $groupIds)->get()->keyBy('id');
        $asking = $this->asking($rows->where('kind', GroupNews::KIND)->filter(fn (MemberNotification $n) => str_ends_with((string) $n->detail, ':ask'))->map(fn (MemberNotification $n) => (int) $n->detail)->all());

        $invites = $this->invites($user, $rows->where('kind', Invites::KIND));
        // A group that isn't there for them anymore is "a group" in what's left about it, and leads nowhere.
        $groups = $groups->union($invites->pluck('group')->filter()->keyBy('id'))->filter(fn (Group $g): bool => $this->groups->mayRead($user, $g));

        $roleIds = $rows->filter(fn (MemberNotification $n) => self::given($n, 'role'))->map(fn (MemberNotification $n) => (int) $n->detail)->all();
        $roles = $roleIds === [] ? collect() : Role::query()->whereIn('id', $roleIds)->pluck('name', 'id');

        $courseIds = $rows->where('kind', 'course')->map(fn (MemberNotification $n) => (int) $n->detail)->all();
        $courses = $courseIds === [] ? collect() : Course::query()->withoutGlobalScope(Course::DELETED)->whereIn('id', $courseIds)->get()->keyBy('id');

        $out = [];
        foreach ($rows as $n) {
            if (str_contains($n->kind, '.')) {
                if (isset($spoken[$n->id])) {
                    $out[] = ['row' => $n, 'actor' => self::who($n, $people)->first(), 'unread' => $n->read_at === null, 'reaction' => null, 'sign' => $n->kind] + $spoken[$n->id];
                }

                continue;
            }
            $what = $n->kind === GroupNews::KIND ? Str::after((string) $n->detail, ':') : null;
            $ask = $what === 'ask' ? $asking[(int) $n->detail] ?? null : null;
            if ($what === 'ask' && $ask === null) {
                continue; // answered a moment ago: the line is on its way out
            }
            $invite = $n->kind === Invites::KIND ? $invites->get((int) $n->detail) : null;
            if ($n->kind === Invites::KIND && ($invite === null || ! $groups->has((int) $n->detail))) {
                continue; // answered, taken back or over: the line goes with the next tidying
            }
            $who = $ask !== null ? collect([$ask['newest']]) : self::who($n, $people);
            $names = self::names($n, $who);
            $post = $n->post_id === null ? null : $posts->get($n->post_id);
            if ($n->post_id !== null && $post === null) {
                continue; // about something that's no longer for them: the whole line goes, with who did it
            }
            $title = $post?->title ?: Str::limit(strip_tags((string) $post?->body), 60) ?: __('forumwright::notifications.untitled');
            $big = str_ends_with((string) $n->detail, '!');
            $reaction = Reactions::known(rtrim((string) $n->detail, '!'));
            [$about, $gone] = explode(':', Str::after((string) $n->detail, ':'), 2) + ['', '']; // "0:gone:Darkroom Club": a group that isn't there any more, by its name
            $key = match ($n->kind) {
                'vote' => $n->reply_id ? 'vote_reply' : 'vote_post',
                // One person's is named ("Mia sent a big Fire to …"); several people's are just reactions.
                'reaction' => ($n->count > 1 || $reaction === null ? 'reactions' : ($big ? 'reaction_big' : 'reaction')).($n->reply_id ? '_reply' : '_post'),
                'helper_owner' => 'helper_owner_'.$n->detail,
                GroupNews::KIND => 'group_'.$what.($ask !== null && $ask['count'] > 1 ? '_many' : ''),
                Invites::KIND => 'group_invite'.($invite?->note === null ? '' : '_words'),
                'group_payment' => 'group_payment_'.$about, // "12:refunded": the group, and what happened
                'course' => 'course_'.$about, // "12:removed"
                'gift' => 'gift_'.$about, // "12:group:Signed print": which one, what it is, and what somebody bought
                default => $n->kind,
            };
            $course = $n->kind === 'course' ? $courses->get((int) $n->detail) : null;
            $group = in_array($n->kind, ['group_owner', 'group_payment', GroupNews::KIND, Invites::KIND], true) || self::given($n, 'group') ? $groups->get((int) $n->detail) : null;
            $url = match (true) {
                $n->kind === 'group_payment' && in_array($about, ['failed', 'address'], true) && Route::has('pro.billing') => route('pro.billing'),
                $group !== null && ! ($n->kind === 'group_payment' && in_array($about, ['removed', 'refunded', 'disputed', 'kept_out'], true)) => $group->url().($what === 'ask' ? '?tab=manage' : ''), // out: nothing to open
                in_array($about, ['teach', 'back', 'own'], true) && $course !== null && $course->status !== Course::DELETED => $course->url(),
                $n->kind === 'gift' => route('forumwright.profile', $user->handle),
                $n->kind === 'mail_waiting' => route('forumwright.replies.waiting'),
                $n->kind === 'passkey_added' => route('forumwright.settings.two-factor'),
                $n->kind === Sources::NOTICE => route('forumwright.kb.edit', (int) $n->detail),
                in_array($n->kind, ['helper_owner', 'helper_many'], true) => url('/admin/ai-helper'),
                $n->kind === 'connect_request' => route('forumwright.connections'),
                in_array($n->kind, ['follow', 'connect_accept'], true) => $who->isNotEmpty() ? route('forumwright.profile', $who[0]->handle) : route('forumwright.notifications'),
                // Whose call it was opens in the chat with them; several people's, the list.
                $n->kind === 'missed_call' => $n->count === 1 && $n->detail !== null ? route('forumwright.messages.show', (int) $n->detail) : route('forumwright.messages'),
                $post === null => route('forumwright.notifications'),
                $n->reply_id !== null && $n->kind !== 'reply' => $post->url().'#r'.$n->reply_id,
                default => $post->url(),
            };
            // The names sit between two marks, so they can be bold wherever a language puts them. Names and titles are
            // saved as they were typed: one that has such a mark in it loses it here, or it would turn on bold.
            $words = str_replace(["\u{2}", "\u{3}"], '', ['names' => $names, 'title' => Str::limit($title, 80), 'product' => $gone, 'role' => $n->kind === 'gift' ? (string) $roles->get((int) $n->detail, __('forumwright::notifications.a_role')) : '',
                'group' => $group->name ?? ($gone !== '' && $n->kind !== 'gift' ? $gone : __('forumwright::notifications.a_group')), 'course' => ($course->title ?? '') !== '' ? $course->title : __('forumwright::notifications.a_course'), 'count' => number_format($ask['count'] ?? 1), 'reaction' => $reaction === null ? '' : Reactions::name($reaction), 'words' => Str::limit((string) $invite?->note, 90)]);
            $said = $n->kind === 'passkey_added' ? __('forumwright::passkeys.bell_'.$n->detail) : __('forumwright::notifications.'.$key, ['names' => "\u{2}{$words['names']}\u{3}"] + $words);
            $out[] = ['row' => $n, 'text' => str_replace(["\u{2}", "\u{3}"], '', $said), 'html' => str_replace(["\u{2}", "\u{3}"], ['<b>', '</b>'], e($said)),
                'url' => $url, 'actor' => $who->first(), 'unread' => $n->read_at === null, 'reaction' => $n->kind === 'reaction' ? $reaction : null, 'sign' => $what === null ? $n->kind : 'group_'.$what];
        }

        return $out;
    }

    /**
     * @param  Collection<int, User>  $people
     * @return Collection<int, User> who did it, the last one first
     */
    private static function who(MemberNotification $n, Collection $people): Collection
    {
        return collect((array) ($n->actors ?? []))->map(fn ($id) => $people->get($id))->filter()->values();
    }

    /** @param Collection<int, User> $who */
    private static function names(MemberNotification $n, Collection $who): string
    {
        $others = max(0, $n->count - 2);

        return match (true) {
            $who->isEmpty() => __('forumwright::notifications.someone'),
            $who->count() === 1 || $n->count === 1 => __('forumwright::notifications.names_one', ['a' => $who[0]->display_name]),
            $n->count === 2 => __('forumwright::notifications.names_two', ['a' => $who[0]->firstName(), 'b' => $who[1]->firstName()]),
            default => trans_choice('forumwright::notifications.names_many', $others, ['a' => $who[0]->firstName(), 'b' => $who[1]->firstName(), 'count' => number_format($others)]),
        };
    }

    /**
     * Who waits to get into these groups: how many, and the last who asked.
     *
     * @param  list<int>  $groupIds
     * @return array<int, array{count: int, newest: User}>
     */
    private function asking(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }
        $waiting = GroupMember::query()->whereIn('group_id', $groupIds)->where('state', 'pending')->groupBy('group_id')
            ->selectRaw('max(id) as newest, count(*) as n')->pluck('n', 'newest');
        $out = [];
        foreach (GroupMember::query()->whereKey($waiting->keys()->all())->with('user:'.implode(',', Faces::COLUMNS))->get() as $m) {
            if ($m->user !== null) {
                $out[$m->group_id] = ['count' => (int) $waiting[$m->id], 'newest' => $m->user];
            }
        }

        return $out;
    }

    /**
     * The invitations these lines are about, by group: the ones they can still answer.
     *
     * @param  Collection<int, MemberNotification>  $lines
     * @return Collection<int, GroupInvite>
     */
    private function invites(User $user, Collection $lines): Collection
    {
        return $lines->isEmpty() ? collect() : GroupInvite::query()->where('user_id', $user->id)->whereIn('group_id', $lines->map(fn (MemberNotification $n) => (int) $n->detail)->all())
            ->whereNull('answer')->where('ends_at', '>', now())->with('group')->get()->keyBy('group_id')->toBase();
    }

    private static function given(MemberNotification $n, string $kind): bool
    {
        return $n->kind === 'gift' && str_contains((string) $n->detail, ':'.$kind.':');
    }
}
