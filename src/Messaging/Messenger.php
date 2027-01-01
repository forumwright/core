<?php

namespace Forumwright\Messaging;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Access\NotYet;
use Forumwright\Embeds\Embeds;
use Forumwright\Links\LinkPreviews;
use Forumwright\Live\Live;
use Forumwright\Members\Blocks;
use Forumwright\Members\Connections;
use Forumwright\Messaging\Jobs\SendMessageNotice;
use Forumwright\Models\Conversation;
use Forumwright\Models\Message;
use Forumwright\Models\Participant;
use Forumwright\Models\Report;
use Forumwright\Models\User;
use Forumwright\Moderation\SpamGuard;
use Forumwright\Support\InTurn;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Every rule about private messages lives here, so the inbox, the API (later) and extensions all obey it:
 *   - starting or sending needs the "Send private messages" permission (New members: Never);
 *   - nobody messages someone who blocked them, or whom they blocked;
 *   - each member chooses who may message them: everyone, people they follow, or nobody;
 *   - a message from someone the recipient doesn't follow arrives as a REQUEST: no read receipts and no
 *     typing until they accept;
 *   - links need the "Post links" permission, like everywhere else;
 *   - sends are rate-limited per member.
 */
final class Messenger
{
    public const MAX_BODY = 4000;

    public const MAX_GROUP = 20;

    public const REACTIONS = ['♥', '👍', '😂', '😮', '🙏'];

    public function __construct(
        private readonly Connection $db,
        private readonly AccessResolver $access,
        private readonly Blocks $blocks,
        private readonly Attachments $attachments,
        private readonly Live $live,
        private readonly Embeds $embeds,
        private readonly LinkPreviews $previews,
    ) {}

    /** Null when $from may message $to, otherwise the reason in words. */
    public function whyNot(User $from, User $to): ?string
    {
        return match (true) {
            $from->is($to) => __('forumwright::messages.not_self'),
            ! $this->access->can($from, 'message.send') => app(NotYet::class)->say($from, 'message.send'),
            $to->anonymized_at !== null || $to->suspended_at !== null || $to->email_verified_at === null || ! $to->isFromHere() => __('forumwright::messages.not_available'),
            $this->blocks->between($from, $to) => __('forumwright::messages.not_available'),
            $to->messages_from === 'nobody' => __('forumwright::messages.closed', ['name' => $to->display_name]),
            $to->messages_from === 'following' && ! $this->follows($to, $from) => __('forumwright::messages.following_only', ['name' => $to->display_name]),
            $to->messages_from === 'connections' && ! app(Connections::class)->connected($to, $from) => __('forumwright::messages.connections_only', ['name' => $to->display_name]),
            default => null,
        };
    }

    /**
     * Start a conversation (or continue the one-to-one that already exists with this person).
     *
     * @param  list<User>  $recipients
     */
    public function start(User $from, array $recipients, string $body, ?string $title = null, ?UploadedFile $picture = null): Conversation
    {
        $recipients = array_values(array_filter($recipients, fn (User $u) => ! $u->is($from)));
        if ($recipients === []) {
            throw ValidationException::withMessages(['to' => __('forumwright::messages.pick_someone')]);
        }
        if (count($recipients) + 1 > self::MAX_GROUP) {
            throw ValidationException::withMessages(['to' => __('forumwright::messages.group_too_big', ['max' => self::MAX_GROUP])]);
        }
        foreach ($recipients as $to) {
            if (($why = $this->whyNot($from, $to)) !== null) {
                throw ValidationException::withMessages(['to' => $why]);
            }
        }
        $this->checkBody($from, $body, $picture);
        $this->limit($from, 'start', SpamGuard::known($from) ? 30 : 10);

        $conversation = count($recipients) === 1 ? $this->existingPair($from, $recipients[0]) : null;
        $conversation ??= $this->db->transaction(function () use ($from, $recipients, $title) {
            $c = Conversation::query()->create([
                'is_group' => count($recipients) > 1,
                'title' => count($recipients) > 1 && $title !== null && trim($title) !== '' ? mb_substr(trim($title), 0, 80) : null,
                'created_by' => $from->id,
            ]);
            $rows = [['conversation_id' => $c->id, 'user_id' => $from->id, 'state' => Participant::ACTIVE, 'joined_at' => now()]];
            foreach ($recipients as $to) {
                $rows[] = ['conversation_id' => $c->id, 'user_id' => $to->id, 'state' => $this->knows($to, $from) ? Participant::ACTIVE : Participant::REQUEST, 'joined_at' => now()];
            }
            Participant::query()->insert($rows);

            return $c;
        });

        $this->write($from, $conversation, $body, null, $picture);

        return $conversation;
    }

    public function send(User $from, Conversation $conversation, string $body, ?int $replyToId = null, ?UploadedFile $picture = null): Message
    {
        $me = $this->participant($from, $conversation);
        if ($me === null || $me->state !== Participant::ACTIVE) {
            throw new AuthorizationException(__('forumwright::messages.accept_first'));
        }
        if (! $this->access->can($from, 'message.send')) {
            throw new AuthorizationException(app(NotYet::class)->say($from, 'message.send'));
        }
        $others = $this->others($conversation, $from);
        if (! $conversation->is_group) {
            $other = $others->first();
            if ($other === null || $other->user === null || $this->blocks->between($from, $other->user) || $other->user->anonymized_at !== null) {
                throw new AuthorizationException(__('forumwright::messages.not_available'));
            }
        }
        $this->checkBody($from, $body, $picture);
        $this->limit($from, 'send', 30);

        if ($replyToId !== null && ! Message::query()->whereKey($replyToId)->where('conversation_id', $conversation->id)->exists()) {
            $replyToId = null;
        }

        $message = $this->write($from, $conversation, $body, $replyToId, $picture);
        if ($this->embeds->trustsWriterOf($message->setRelation('author', $from))) {
            $urls = LinkPreviews::urls(MessageFormatter::toHtml($message->body)->toHtml());
            $this->previews->getInLine(array_slice(array_values(array_filter($urls, fn (string $url): bool => ! LinkPreviews::personal($url))), 0, 1));
        }

        return $message;
    }

    public function accept(User $user, Conversation $conversation): void
    {
        $this->setState($user, $conversation, Participant::REQUEST, Participant::ACTIVE);
        $this->markRead($user, $conversation);
    }

    /** Decline a request or leave a conversation: it disappears from the inbox. */
    public function leave(User $user, Conversation $conversation): void
    {
        Participant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)
            ->update(['state' => Participant::LEFT, 'left_at' => now()]);
    }

    public function markRead(User $user, Conversation $conversation): void
    {
        Participant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)
            ->where('last_read_message_id', '<', $conversation->last_message_id)
            ->update(['last_read_message_id' => $conversation->last_message_id]);
    }

    public function toggleMute(User $user, Conversation $conversation): bool
    {
        $p = $this->participant($user, $conversation) ?? throw new AuthorizationException;
        $p->forceFill(['muted' => ! $p->muted])->save();

        return $p->muted;
    }

    public function react(User $user, Message $message, string $emoji): void
    {
        if (! in_array($emoji, self::REACTIONS, true) || $message->deleted_at !== null) {
            return;
        }
        $me = $this->participant($user, $message->conversation()->firstOrFail());
        if ($me === null || $me->state !== Participant::ACTIVE) {
            throw new AuthorizationException;
        }
        $existing = $this->db->table('message_reactions')->where(['message_id' => $message->id, 'user_id' => $user->id, 'emoji' => $emoji]);
        $existing->exists()
            ? $existing->delete()
            : $this->db->table('message_reactions')->insertOrIgnore(['message_id' => $message->id, 'user_id' => $user->id, 'emoji' => $emoji]);
    }

    /** Authors can delete their own messages: the text and picture go, "Message deleted" stays in place. */
    public function delete(User $user, Message $message): void
    {
        if ($message->user_id !== $user->id) {
            throw new AuthorizationException;
        }
        $this->attachments->delete($message->attachment_path);
        $message->forceFill(['body' => '', 'attachment_path' => null, 'deleted_at' => now()])->save();
    }

    /** A moderator removes a reported message (logged; the author sees "Message deleted"). */
    public function moderatorDelete(User $moderator, Message $message, string $why): void
    {
        if (! $this->access->can($moderator, 'moderate.posts')) {
            throw new AuthorizationException;
        }
        $this->attachments->delete($message->attachment_path);
        $message->forceFill(['body' => '', 'attachment_path' => null, 'deleted_at' => now()])->save();
        app(AuditLog::class)->record($moderator, 'message.delete', 'message', $message->id, ['why' => $why, 'author' => $message->user_id]);
    }

    /**
     * What a moderator sees for a reported message: it and the few before it, nothing else.
     *
     * @return Collection<int, Message>
     */
    public function reportContext(Message $message, int $before = 3): Collection
    {
        return Message::query()->where('conversation_id', $message->conversation_id)->where('id', '<=', $message->id)
            ->orderByDesc('id')->limit($before + 1)->with('author:id,handle,display_name')->get()->reverse()->values();
    }

    public function report(User $reporter, Message $message, string $reason, ?string $note = null): Report
    {
        $p = $this->participant($reporter, $message->conversation()->firstOrFail());
        if ($p === null || $message->user_id === $reporter->id) {
            throw new AuthorizationException;
        }
        $reason = in_array($reason, Report::REASONS, true) ? $reason : 'other';
        $this->limit($reporter, 'report', 20);

        return Report::query()->firstOrCreate( // an open one isn't doubled; one that was closed doesn't stop a new one
            ['reporter_id' => $reporter->id, 'subject_type' => 'message', 'subject_id' => $message->id, 'status' => 'open'],
            ['subject_user_id' => $message->user_id, 'reason' => $reason, 'note' => $note !== null ? mb_substr($note, 0, 1000) : null],
        );
    }

    /** Conversations with something unread, for the header badge: one query. */
    public function unreadCount(User $user): int
    {
        return $this->unread($user)->count();
    }

    public function unread(User $user): Builder
    {
        return $this->db->table('conversation_participants')
            ->join('conversations', 'conversations.id', '=', 'conversation_participants.conversation_id')
            ->where('conversation_participants.user_id', $user->id)
            ->whereIn('conversation_participants.state', [Participant::ACTIVE, Participant::REQUEST])
            ->whereColumn('conversations.last_message_id', '>', 'conversation_participants.last_read_message_id');
    }

    public function requestCount(User $user): int
    {
        return Participant::query()->where('user_id', $user->id)->where('state', Participant::REQUEST)->count();
    }

    /**
     * The inbox, newest first. A fixed number of queries whatever its length: participants with their
     * conversation, then everyone else in those conversations with their member, then the last messages.
     *
     * @return Collection<int, array{conversation: Conversation, me: Participant, others: Collection<int, User>, last: Message|null, unread: bool}>
     */
    public function inbox(User $user, string $tab = 'all', int $limit = 40): Collection
    {
        $states = $tab === 'requests' ? [Participant::REQUEST] : [Participant::ACTIVE];
        $mine = Participant::query()
            ->where('conversation_participants.user_id', $user->id)
            ->whereIn('conversation_participants.state', $states)
            ->join('conversations', 'conversations.id', '=', 'conversation_participants.conversation_id')
            ->when($tab === 'unread', fn ($q) => $q->whereColumn('conversations.last_message_id', '>', 'conversation_participants.last_read_message_id'))
            ->orderByDesc('conversations.last_message_at')->orderByDesc('conversations.id')
            ->limit($limit)
            ->select('conversation_participants.*')
            ->with('conversation')
            ->get();
        if ($mine->isEmpty()) {
            return collect();
        }
        $ids = $mine->pluck('conversation_id')->all();
        $everyone = Participant::query()->whereIn('conversation_id', $ids)->where('user_id', '!=', $user->id)
            ->with('user:id,handle,display_name,avatar_path,anonymized_at')->get()->groupBy('conversation_id');
        $lastIds = $mine->map(fn (Participant $p) => $p->conversation?->last_message_id)->filter()->all();
        $last = Message::query()->whereIn('id', $lastIds)->get()->keyBy('id');

        return $mine->map(function (Participant $p) use ($everyone, $last) {
            /** @var Conversation $c */
            $c = $p->conversation;

            return [
                'conversation' => $c,
                'me' => $p,
                'others' => ($everyone[$c->id] ?? collect())->map(fn (Participant $o) => $o->user)->filter()->values(),
                'last' => $last[$c->last_message_id] ?? null,
                'unread' => $c->last_message_id > $p->last_read_message_id,
            ];
        })->values();
    }

    /**
     * The newest messages (or the ones before $beforeId), oldest first, with authors, replies and reactions.
     *
     * @return Collection<int, Message>
     */
    public function messages(Conversation $conversation, ?int $beforeId = null, int $limit = 50): Collection
    {
        return Message::query()->where('conversation_id', $conversation->id)
            ->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))
            ->orderByDesc('id')->limit($limit)
            ->with(['author:id,handle,display_name,avatar_path,trust_level', 'replyTo:id,user_id,body,deleted_at', 'replyTo.author:id,display_name', 'reactions'])
            ->get()->reverse()->values();
    }

    public function participant(User $user, Conversation $conversation): ?Participant
    {
        return Participant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)->first();
    }

    /** @return Collection<int, Participant> */
    public function others(Conversation $conversation, User $user): Collection
    {
        return Participant::query()->where('conversation_id', $conversation->id)->where('user_id', '!=', $user->id)->with('user')->get();
    }

    /** Typing: a short-lived flag per member, shown only to accepted conversations, and only if they share it. */
    public function typing(User $user, Conversation $conversation): void
    {
        if ($user->share_typing) {
            Cache::put($this->typingKey($conversation->id, $user->id), true, 6);
        }
    }

    /**
     * First names of who's typing now (never yourself, never in requests).
     *
     * @param  Collection<int, Participant>  $others
     * @return list<string>
     */
    public function typingNames(Conversation $conversation, Collection $others): array
    {
        $names = [];
        foreach ($others as $p) {
            if ($p->state === Participant::ACTIVE && $p->user && Cache::get($this->typingKey($conversation->id, $p->user_id))) {
                $names[] = strtok($p->user->display_name, ' ') ?: $p->user->display_name;
            }
        }

        return $names;
    }

    /**
     * Who has read $viewer's latest message. Both sides must share read receipts (if you hide yours,
     * you don't see others'), and requests never show them.
     *
     * @param  Collection<int, Participant>  $others
     * @return list<string>
     */
    public function seenBy(User $viewer, Conversation $conversation, Collection $others): array
    {
        if (! $viewer->share_read_receipts) {
            return [];
        }
        $myLast = (int) Message::query()->where('conversation_id', $conversation->id)->where('user_id', $viewer->id)->max('id');
        if ($myLast === 0 || $myLast !== $conversation->last_message_id) {
            return [];
        }
        $names = [];
        foreach ($others as $p) {
            if ($p->state === Participant::ACTIVE && $p->user && $p->user->share_read_receipts && $p->last_read_message_id >= $myLast) {
                $names[] = strtok($p->user->display_name, ' ') ?: $p->user->display_name;
            }
        }

        return $names;
    }

    private function write(User $from, Conversation $conversation, string $body, ?int $replyToId, ?UploadedFile $picture): Message
    {
        $file = $picture ? $this->attachments->store($conversation->id, $picture) : null;

        return $this->db->transaction(function () use ($from, $conversation, $body, $replyToId, $file) {
            InTurn::hold('conversations', $conversation->id);
            $message = Message::query()->create([
                'conversation_id' => $conversation->id, 'user_id' => $from->id, 'body' => trim($body), 'reply_to_id' => $replyToId,
                'attachment_path' => $file['path'] ?? null, 'attachment_width' => $file['width'] ?? null, 'attachment_height' => $file['height'] ?? null,
            ]);
            $conversation->forceFill(['last_message_id' => $message->id, 'last_message_at' => $message->created_at])->save();
            Participant::query()->where('conversation_id', $conversation->id)->where('user_id', $from->id)
                ->update(['last_read_message_id' => $message->id]);
            if (! $conversation->is_group) {
                // A one-to-one the other person had left comes back to their inbox (as a request again if they don't follow you).
                Participant::query()->where('conversation_id', $conversation->id)->where('user_id', '!=', $from->id)
                    ->where('state', Participant::LEFT)
                    ->update(['state' => Participant::REQUEST, 'left_at' => null]);
            }
            Cache::forget($this->typingKey($conversation->id, $from->id));
            // Everyone else's message count, at once where pushes are on.
            $this->live->user(...Participant::query()->where('conversation_id', $conversation->id)->where('user_id', '!=', $from->id)
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all());

            // Email the others later, only if they still haven't read it (see SendMessageNotice).
            $delay = max(0, (int) config('forumwright.message_email_delay', 120));
            foreach (Participant::query()->where('conversation_id', $conversation->id)->where('user_id', '!=', $from->id)
                ->whereIn('state', [Participant::ACTIVE, Participant::REQUEST])->where('muted', false)->pluck('id') as $participantId) {
                SendMessageNotice::dispatch((int) $participantId, $message->id)->delay(now()->addSeconds($delay))->afterCommit();
            }

            return $message;
        });
    }

    /**
     * A line the site writes in a chat about what one of them did (Pro: a call), said in words in $body and drawn by its
     * kind. Nobody is emailed. A quiet one isn't unread for whoever had read everything before it.
     *
     * @param  array<string, mixed>  $meta
     */
    public function line(User $from, Conversation $conversation, string $kind, string $body, array $meta, bool $quiet): Message
    {
        return $this->db->transaction(function () use ($from, $conversation, $kind, $body, $meta, $quiet) {
            $before = (int) Conversation::query()->whereKey($conversation->id)->lockForUpdate()->value('last_message_id');
            $message = Message::query()->create(['conversation_id' => $conversation->id, 'user_id' => $from->id, 'body' => $body, 'kind' => $kind, 'meta' => $meta]);
            Conversation::query()->whereKey($conversation->id)->update(['last_message_id' => $message->id, 'last_message_at' => $message->created_at]);
            Participant::query()->where('conversation_id', $conversation->id)
                ->where(fn ($q) => $q->where('user_id', $from->id)->when($quiet, fn ($q) => $q->orWhere('last_read_message_id', '>=', $before)))
                ->update(['last_read_message_id' => $message->id]);
            $this->live->user(...Participant::query()->where('conversation_id', $conversation->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all());

            return $message;
        });
    }

    private function checkBody(User $from, string $body, ?UploadedFile $picture): void
    {
        $text = trim($body);
        if ($text === '' && $picture === null) {
            throw ValidationException::withMessages(['body' => __('forumwright::messages.empty')]);
        }
        if (mb_strlen($text) > self::MAX_BODY) {
            throw ValidationException::withMessages(['body' => __('forumwright::messages.too_long', ['max' => number_format(self::MAX_BODY)])]);
        }
        if (MessageFormatter::hasLink($text) && ! $this->access->can($from, 'post.links')) {
            throw ValidationException::withMessages(['body' => app(NotYet::class)->say($from, 'post.links')]);
        }
        if ($picture !== null && ! $this->access->can($from, 'upload.create')) {
            throw ValidationException::withMessages(['picture' => app(NotYet::class)->say($from, 'upload.create')]);
        }
    }

    private function limit(User $user, string $what, int $perMinute): void
    {
        $key = "messages:{$what}:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            throw ValidationException::withMessages(['body' => __('forumwright::messages.slow_down', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key, 60);
    }

    /** The one-to-one conversation these two already have, if any (nothing changes). */
    public function pairWith(User $a, User $b): ?int
    {
        $id = $this->db->table('conversation_participants as pa')
            ->join('conversation_participants as pb', 'pb.conversation_id', '=', 'pa.conversation_id')
            ->join('conversations', 'conversations.id', '=', 'pa.conversation_id')
            ->where('conversations.is_group', false)
            ->where('pa.user_id', $a->id)->where('pb.user_id', $b->id)
            ->where('pa.state', '!=', Participant::LEFT)
            ->value('pa.conversation_id');

        return $id === null ? null : (int) $id;
    }

    private function existingPair(User $a, User $b): ?Conversation
    {
        $id = $this->db->table('conversation_participants as pa')
            ->join('conversation_participants as pb', 'pb.conversation_id', '=', 'pa.conversation_id')
            ->join('conversations', 'conversations.id', '=', 'pa.conversation_id')
            ->where('conversations.is_group', false)
            ->where('pa.user_id', $a->id)->where('pb.user_id', $b->id)
            ->value('pa.conversation_id');
        if ($id === null) {
            return null;
        }
        // Coming back to it: the starter is active again.
        Participant::query()->where('conversation_id', $id)->where('user_id', $a->id)->update(['state' => Participant::ACTIVE, 'left_at' => null]);

        return Conversation::query()->find($id);
    }

    private function setState(User $user, Conversation $conversation, string $from, string $to): void
    {
        $changed = Participant::query()->where('conversation_id', $conversation->id)->where('user_id', $user->id)
            ->where('state', $from)->update(['state' => $to]);
        if ($changed === 0 && $this->participant($user, $conversation)?->state !== $to) {
            throw new AuthorizationException;
        }
    }

    /** Someone they follow or are connected with: a first message goes to their inbox, not Requests. */
    private function knows(User $member, User $sender): bool
    {
        return $this->follows($member, $sender) || app(Connections::class)->connected($member, $sender);
    }

    private function follows(User $follower, User $followee): bool
    {
        return $this->db->table('follows')->where('follower_id', $follower->id)->where('followee_id', $followee->id)->exists();
    }

    private function typingKey(int $conversationId, int $userId): string
    {
        return "fw:typing:{$conversationId}:{$userId}";
    }
}
