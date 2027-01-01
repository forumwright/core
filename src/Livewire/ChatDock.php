<?php

namespace Forumwright\Livewire;

use Forumwright\Access\NotYet;
use Forumwright\Embeds\Embeds;
use Forumwright\Members\Connections;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\ConnectionLabel;
use Forumwright\Models\Conversation;
use Forumwright\Models\Message;
use Forumwright\Models\Participant;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The chat dock: chat windows along the bottom of any page, beside a Chats panel (who's online among your
 * connections, your conversations, search). The same conversations as the Messages page: what you send here is
 * there, what you read here is read there. Closed, it costs the page nothing (the count comes from the layout).
 * Windows are kept per browser (app.js restores them on the next page), at most three open at once.
 *
 * A window is "c<id>" (a conversation) or "u<id>" (someone you haven't talked to yet: the first message starts it).
 */
final class ChatDock extends Component
{
    use TakesUploads;

    public const MAX_WINDOWS = 3;

    private const MESSAGES = 30;

    public bool $panel = false;

    public string $search = '';

    /** @var list<array{key: string, min: bool}> */
    public array $windows = [];

    /** @var array<string, string> */
    public array $drafts = [];

    /** @var array<string, int|null> */
    #[Locked]
    public array $replyTo = [];

    /** @var array<string, mixed> a picture per window, as uploaded (anything else is ignored) */
    public array $pictures = [];

    /** @var array<string, string> */
    public array $problems = [];

    #[Locked]
    public int $unread = 0;

    /** On a phone: the full-screen sheet is open, showing the list or one chat ($active). */
    public bool $sheet = false;

    public ?string $active = null;

    /**
     * On a phone: the newest message to show beside the chat head for a moment ("c<id>", their id, a line of it).
     *
     * @var array{key: string, user: int, body: string}|null
     */
    #[Locked]
    public ?array $peek = null;

    public function mount(int $unread = 0): void
    {
        $this->unread = $unread;
    }

    /**
     * The windows this browser had open on the last page (app.js keeps them). Only ones still yours come back.
     *
     * @param  array<int, mixed>  $windows
     */
    public function restore(array $windows): void
    {
        $saved = [];
        foreach (array_slice($windows, 0, self::MAX_WINDOWS) as $w) {
            if (is_array($w) && is_string($w['key'] ?? null) && $this->target((string) $w['key']) !== null) {
                $saved[(string) $w['key']] = ['key' => (string) $w['key'], 'min' => (bool) ($w['min'] ?? false)];
            }
        }
        // A window opened before this arrived (a "Message" click right after the page loaded) stays, and stays newest.
        foreach ($this->windows as $w) {
            unset($saved[$w['key']]);
        }
        $this->windows = array_slice([...array_values($saved), ...$this->windows], -self::MAX_WINDOWS);
    }

    public function togglePanel(): void
    {
        $this->panel = ! $this->panel;
        $this->search = '';
    }

    public function openConversation(int $id, bool $phone = false): void
    {
        $phone ? $this->openPhone('c'.$id) : $this->open('c'.$id);
    }

    /** "Message" from anywhere: their conversation with you if there is one, else a new window to them. */
    public function openUser(int $id, bool $phone = false): void
    {
        $me = $this->me();
        $them = User::query()->active()->fromHere()->find($id);
        if ($them === null || $them->is($me)) {
            return;
        }
        $pair = app(Messenger::class)->pairWith($me, $them);
        $key = $pair !== null ? 'c'.$pair : 'u'.$them->id;
        $phone ? $this->openPhone($key) : $this->open($key);
    }

    /** Phone: the chat head opens the sheet on the list. */
    public function openSheet(): void
    {
        $this->sheet = true;
        $this->active = null;
        $this->peek = null;
        $this->search = '';
    }

    public function closeSheet(): void
    {
        $this->sheet = false;
        $this->active = null;
    }

    public function dismissPeek(): void
    {
        $this->peek = null;
    }

    /** Phone: from a chat back to the list. */
    public function back(): void
    {
        $this->active = null;
    }

    /** Phone, sheet closed: something new came in. The newest unread message from someone else, to show beside the head. */
    public function peekNewest(): void
    {
        $me = $this->me();
        $row = app(Messenger::class)->inbox($me, 'unread', 1)->first();
        $last = $row['last'] ?? null;
        $this->peek = $last instanceof Message && $last->user_id !== $me->id && $last->deleted_at === null
            ? ['key' => 'c'.$last->conversation_id, 'user' => (int) $last->user_id, 'body' => Str::limit($last->body !== '' ? $last->body : __('forumwright::messages.picture'), 90)]
            : null;
    }

    public function close(string $key): void
    {
        $this->windows = array_values(array_filter($this->windows, fn ($w) => $w['key'] !== $key));
        unset($this->drafts[$key], $this->replyTo[$key], $this->pictures[$key], $this->problems[$key]);
        if ($this->active === $key) {
            $this->active = null;
        }
    }

    public function toggleMin(string $key): void
    {
        $this->windows = array_map(fn ($w) => $w['key'] === $key ? ['key' => $key, 'min' => ! $w['min']] : $w, $this->windows);
    }

    /** Typing in a window tells the others (Livewire passes no key when the whole list changes at once). */
    public function updatedDrafts(mixed $value, ?string $key = null): void
    {
        if ($key === null) {
            return;
        }
        $target = $this->target($key);
        if ($target instanceof Conversation && is_string($value) && $value !== '') {
            app(Messenger::class)->typing($this->me(), $target);
        }
    }

    public function send(string $key): void
    {
        $target = $this->target($key);
        if ($target === null) {
            return;
        }
        $body = (string) ($this->drafts[$key] ?? '');
        $picture = ($this->pictures[$key] ?? null) instanceof TemporaryUploadedFile ? $this->pictures[$key] : null;
        unset($this->problems[$key]);
        if (mb_strlen($body) > Messenger::MAX_BODY) {
            $this->problems[$key] = __('forumwright::messages.too_long', ['max' => number_format(Messenger::MAX_BODY)]);

            return;
        }
        if ($picture !== null && (! ($is = str_starts_with((string) $picture->getMimeType(), 'image/')) || $picture->getSize() > 8192 * 1024)) {
            $this->problems[$key] = __($is ? 'forumwright::members.picture_too_large' : 'forumwright::messages.picture_invalid');

            return;
        }
        $messenger = app(Messenger::class);
        $newKey = $key;
        try {
            if ($target instanceof User) {
                $c = $messenger->start($this->me(), [$target], $body, null, $picture);
                $newKey = 'c'.$c->id;
                $this->windows = array_map(fn ($w) => $w['key'] === $key ? ['key' => $newKey, 'min' => false] : $w, $this->windows);
                if ($this->active === $key) {
                    $this->active = $newKey;
                }
            } else {
                $messenger->send($this->me(), $target, $body, $this->replyTo[$key] ?? null, $picture);
            }
            // Emptied, not removed: the text box follows an empty value, but keeps its text when the key is gone.
            $this->drafts[$newKey] = '';
            unset($this->replyTo[$key], $this->pictures[$key]);
            if ($newKey !== $key) {
                unset($this->drafts[$key]);
            }
        } catch (AuthorizationException $e) {
            $this->problems[$key] = $e->getMessage();
        } catch (ValidationException $e) {
            $this->problems[$key] = (string) collect($e->errors())->flatten()->first();
        }
    }

    public function react(string $key, int $messageId, string $emoji): void
    {
        $message = $this->messageIn($key, $messageId);
        if ($message !== null && in_array($emoji, Messenger::REACTIONS, true)) {
            app(Messenger::class)->react($this->me(), $message, $emoji);
        }
    }

    public function reply(string $key, int $messageId): void
    {
        $this->replyTo[$key] = $this->messageIn($key, $messageId)?->id;
    }

    public function cancelReply(string $key): void
    {
        unset($this->replyTo[$key]);
    }

    public function clearPicture(string $key): void
    {
        unset($this->pictures[$key]);
    }

    public function accept(string $key): void
    {
        $target = $this->target($key);
        if ($target instanceof Conversation) {
            app(Messenger::class)->accept($this->me(), $target);
        }
    }

    public function decline(string $key): void
    {
        $target = $this->target($key);
        if ($target instanceof Conversation) {
            app(Messenger::class)->leave($this->me(), $target);
        }
        $this->close($key);
    }

    public function render(Messenger $messenger, Connections $connections): View
    {
        $me = $this->me();
        $panel = null;
        if ($this->panel || ($this->sheet && $this->active === null)) {
            $term = trim(ltrim($this->search, '@'));
            // Requests first (they're waiting for an answer), tagged; then the conversations, newest first.
            $requests = $messenger->inbox($me, 'requests', 5)->map(fn ($r) => $r + ['request' => true]);
            $panel = ['inbox' => $requests->concat($messenger->inbox($me, 'all', 12)->map(fn ($r) => $r + ['request' => false])), 'requests' => max(0, $messenger->requestCount($me) - $requests->count()), // more than the five shown: a link to them all
                'online' => $this->onlineConnections($me, $connections), 'found' => mb_strlen($term) >= 2 ? $this->find($me, $term, $connections) : collect()];
        }
        $wins = [];
        $labels = $connections->enabled() ? $connections->labels() : collect();
        foreach ($this->windows as $w) {
            $target = $this->target($w['key']);
            if ($target === null) {
                continue;
            }
            $wins[] = $target instanceof User ? $this->newWindow($w, $me, $target, $messenger, $connections, $labels) : $this->window($w, $me, $target, $messenger, $connections, $labels);
        }
        // Phone: the one open chat, read like a window that's open.
        $phoneChat = null;
        if ($this->sheet && $this->active !== null) {
            $target = $this->target($this->active);
            if ($target === null) {
                $this->active = null;
            } else {
                $w = ['key' => $this->active, 'min' => false];
                $phoneChat = $target instanceof User ? $this->newWindow($w, $me, $target, $messenger, $connections, $labels) : $this->window($w, $me, $target, $messenger, $connections, $labels);
            }
        }
        if ($this->sheet && $this->active === null && $panel === null) {
            $panel = ['inbox' => collect(), 'requests' => 0, 'online' => collect(), 'found' => collect()];
        }
        $peekUser = $this->peek !== null ? User::query()->find($this->peek['user'], ['id', 'handle', 'display_name', 'avatar_path']) : null;
        $unread = $this->panel || $this->sheet || $wins !== [] || $this->peek !== null ? $messenger->unreadCount($me) : $this->unread;

        return view('forumwright::livewire.chat-dock', ['me' => $me, 'panelData' => $panel, 'wins' => $wins, 'count' => $unread, 'phoneChat' => $phoneChat, 'peekUser' => $peekUser,
            'reactions' => Messenger::REACTIONS, 'word' => $connections->enabled() ? $connections->word() : null]);
    }

    /**
     * @param  array{key: string, min: bool}  $w
     * @param  Collection<int, ConnectionLabel>  $labels
     * @return array<string, mixed>
     */
    private function window(array $w, User $me, Conversation $c, Messenger $messenger, Connections $connections, Collection $labels): array
    {
        $mine = $messenger->participant($me, $c);
        $others = $messenger->others($c, $me);
        $people = $others->pluck('user')->filter()->values();
        $first = $c->is_group ? null : $people->first();
        $state = (string) $mine?->state;
        $unread = $mine !== null && $c->last_message_id > $mine->last_read_message_id;
        $thread = $w['min'] ? collect() : $messenger->messages($c, null, self::MESSAGES);
        $typing = [];
        $seen = [];
        if (! $w['min'] && $state === Participant::ACTIVE) {
            $messenger->markRead($me, $c);
            $unread = false;
            $typing = $messenger->typingNames($c, $others);
            $seen = $messenger->seenBy($me, $c, $others);
            app(Embeds::class)->primeMessages($thread);
        }
        $link = $first instanceof User && $connections->enabled() ? $connections->between($me, $first) : null;

        return ['key' => $w['key'], 'min' => $w['min'], 'conversation' => $c, 'state' => $state, 'people' => $people, 'first' => $first,
            'title' => $c->title ?: $people->pluck('display_name')->join(', '), 'thread' => $thread, 'typing' => $typing, 'seen' => $seen, 'unread' => $unread,
            'online' => $first instanceof User && $connections->seesOnline($me, $first) && $first->last_seen_at?->gt(now()->subMinutes(5)),
            'label' => $link?->isAccepted() ? $labels->get($link->label_id)?->nameFor($link->subject_id, (int) $first->id) : null,
            'replying' => ($id = $this->replyTo[$w['key']] ?? null) ? $thread->firstWhere('id', $id) : null,
            'why' => $me->can('message.send') ? null : app(NotYet::class)->say($me, 'message.send')];
    }

    /**
     * @param  array{key: string, min: bool}  $w
     * @param  Collection<int, ConnectionLabel>  $labels
     * @return array<string, mixed>
     */
    private function newWindow(array $w, User $me, User $them, Messenger $messenger, Connections $connections, Collection $labels): array
    {
        $link = $connections->enabled() ? $connections->between($me, $them) : null;

        return ['key' => $w['key'], 'min' => $w['min'], 'conversation' => null, 'state' => 'new', 'people' => collect([$them]), 'first' => $them,
            'title' => $them->display_name, 'thread' => collect(), 'typing' => [], 'seen' => [], 'unread' => false, 'replying' => null,
            'online' => $connections->seesOnline($me, $them) && $them->last_seen_at?->gt(now()->subMinutes(5)),
            'label' => $link?->isAccepted() ? $labels->get($link->label_id)?->nameFor($link->subject_id, $them->id) : null,
            'why' => $messenger->whyNot($me, $them)];
    }

    /** @return Collection<int, User> connections online now who show it to this member (eight at most, two queries) */
    private function onlineConnections(User $me, Connections $connections): Collection
    {
        if (! $connections->enabled()) {
            return collect();
        }
        $ids = $connections->connectedIds($me);

        return $ids === [] ? collect() : User::query()->active()->whereIn('id', $ids)->where('last_seen_at', '>', now()->subMinutes(5))
            ->whereIn('online_to', ['everyone', 'connections'])->where(fn ($q) => $q->where('online_to', 'connections')->orWhere('show_online', true))
            ->orderByDesc('last_seen_at')->limit(8)->get(['id', 'handle', 'display_name', 'avatar_path', 'last_seen_at']);
    }

    /** @return Collection<int, User> people to message: connections first, then anyone (six) */
    private function find(User $me, string $term, Connections $connections): Collection
    {
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $mine = $connections->enabled() ? $connections->connectedIds($me) : [];
        $found = User::query()->active()->people()->fromHere()->arrived()->where('id', '!=', $me->id)
            ->where(fn ($q) => $q->whereLike('handle', mb_strtolower($like))->orWhereLike('display_name', $like))
            ->orderBy('handle')->limit(12)->get(['id', 'handle', 'display_name', 'avatar_path']);

        return $found->sortBy(fn (User $u) => in_array($u->id, $mine, true) ? 0 : 1)->take(6)->values();
    }

    private function openPhone(string $key): void
    {
        if ($this->target($key) === null) {
            return;
        }
        $this->sheet = true;
        $this->active = $key;
        $this->peek = null;
    }

    private function open(string $key): void
    {
        if ($this->target($key) === null) {
            return;
        }
        $this->panel = false;
        $existing = array_values(array_filter($this->windows, fn ($w) => $w['key'] !== $key));
        // The newest window goes nearest the panel; the oldest closes when a fourth opens.
        $this->windows = array_slice([...$existing, ['key' => $key, 'min' => false]], -self::MAX_WINDOWS);
    }

    /** What a window key points at, if it's still this member's to open. */
    private function target(string $key): Conversation|User|null
    {
        if (! preg_match('/^([cu])(\d{1,18})$/', $key, $m)) {
            return null;
        }
        $me = $this->me();
        if ($m[1] === 'u') {
            $them = User::query()->active()->fromHere()->arrived()->find((int) $m[2], ['id', 'handle', 'display_name', 'avatar_path', 'last_seen_at', 'online_to', 'show_online', 'messages_from', 'anonymized_at', 'suspended_at', 'email_verified_at']);

            return $them !== null && ! $them->is($me) ? $them : null;
        }
        $c = Conversation::query()->find((int) $m[2]);
        $p = $c === null ? null : app(Messenger::class)->participant($me, $c);

        return $p !== null && $p->state !== Participant::LEFT ? $c : null;
    }

    private function messageIn(string $key, int $messageId): ?Message
    {
        $target = $this->target($key);

        return $target instanceof Conversation ? Message::query()->whereKey($messageId)->where('conversation_id', $target->id)->first() : null;
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
