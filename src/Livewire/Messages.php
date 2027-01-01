<?php

namespace Forumwright\Livewire;

use Forumwright\Access\NotYet;
use Forumwright\Embeds\Embeds;
use Forumwright\Members\Blocks;
use Forumwright\Members\Handle;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\Conversation;
use Forumwright\Models\Message;
use Forumwright\Models\Participant;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The inbox: conversation list, the open conversation and "new message", in one page. The snapshot holds
 * only ids and form text; everything else is read fresh on each render (and every few seconds while open).
 */
#[Layout('forumwright::layouts.app', ['wide' => true])]
#[Title('Messages')]
final class Messages extends Component
{
    use TakesUploads;

    #[Url(as: 'show', except: 'all')]
    public string $tab = 'all';

    #[Locked]
    public ?int $conversationId = null;

    public bool $composing = false;

    /** @var list<int> */
    #[Locked]
    public array $to = [];

    public string $search = '';

    public string $title = '';

    public string $draft = '';

    #[Locked]
    public ?int $replyTo = null;

    /** @var TemporaryUploadedFile|null */
    public $picture = null;

    /** How many of the open conversation's messages are loaded: only "Older messages" raises it. */
    #[Locked]
    public int $show = 50;

    public ?int $reporting = null;

    public string $reportReason = 'spam';

    public function mount(?Conversation $conversation = null): void
    {
        $me = $this->me();
        if ($conversation !== null && $conversation->exists) {
            $mine = app(Messenger::class)->participant($me, $conversation);
            abort_if($mine === null, 404);
            $this->conversationId = $conversation->id;
            if ($mine->state === Participant::REQUEST) {
                $this->tab = 'requests';
            }
        }
        if (request()->routeIs('forumwright.messages.new') || request()->query('to')) {
            $this->composing = true;
            $handle = Handle::normalize((string) request()->query('to', ''));
            $person = $handle !== '' ? self::findable()->where('handle', $handle)->first() : null;
            if ($person && ! $person->is($me)) {
                $this->to = [$person->id];
            }
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['all', 'unread', 'requests'], true) ? $tab : 'all';
    }

    public function open(int $id): void
    {
        $c = Conversation::query()->findOrFail($id);
        abort_if(app(Messenger::class)->participant($this->me(), $c) === null, 404);
        $this->conversationId = $id;
        $this->composing = false;
        $this->resetComposer();
    }

    public function back(): void
    {
        $this->conversationId = null;
        $this->composing = false;
    }

    public function compose(): void
    {
        $this->composing = true;
        $this->conversationId = null;
        $this->to = [];
        $this->search = '';
        $this->title = '';
        $this->resetComposer();
    }

    /** @return Builder<User> who a message can be addressed to */
    private static function findable(): Builder
    {
        return User::query()->active()->people()->fromHere()->arrived();
    }

    public function addRecipient(int $id): void
    {
        if (! in_array($id, $this->to, true) && count($this->to) < Messenger::MAX_GROUP - 1 && self::findable()->whereKey($id)->exists()) {
            $this->to[] = $id;
        }
        $this->search = '';
    }

    public function removeRecipient(int $id): void
    {
        $this->to = array_values(array_filter($this->to, fn ($x) => $x !== $id));
    }

    public function updatedDraft(): void
    {
        if ($this->conversationId && $this->draft !== '') {
            app(Messenger::class)->typing($this->me(), $this->current());
        }
    }

    public function send(): void
    {
        $this->validate(['draft' => 'nullable|string|max:'.Messenger::MAX_BODY, 'picture' => 'nullable|image|max:8192']);
        $messenger = app(Messenger::class);
        try {
            if ($this->composing) {
                $people = User::query()->whereIn('id', $this->to)->get()->all();
                $conversation = $messenger->start($this->me(), $people, $this->draft, $this->title, $this->picture);
                $this->composing = false;
                $this->conversationId = $conversation->id;
                $this->tab = 'all';
            } else {
                $messenger->send($this->me(), $this->current(), $this->draft, $this->replyTo, $this->picture);
            }
            $this->resetComposer();
        } catch (AuthorizationException $e) {
            $this->addError('draft', $e->getMessage());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(in_array($field, ['to', 'picture'], true) ? $field : 'draft', $messages[0]);
            }
        }
    }

    // @phpstan-ignore doors.asksNobody (only a message of the open conversation, whose number is locked)
    public function replyToMessage(int $id): void
    {
        $this->replyTo = Message::query()->whereKey($id)->where('conversation_id', $this->conversationId)->exists() ? $id : null;
    }

    public function cancelReply(): void
    {
        $this->replyTo = null;
    }

    public function clearPicture(): void
    {
        $this->picture = null;
    }

    public function react(int $messageId, string $emoji): void
    {
        $message = Message::query()->whereKey($messageId)->where('conversation_id', $this->conversationId)->firstOrFail();
        $this->guard(fn () => app(Messenger::class)->react($this->me(), $message, $emoji));
    }

    public function deleteMessage(int $messageId): void
    {
        $message = Message::query()->whereKey($messageId)->where('conversation_id', $this->conversationId)->firstOrFail();
        $this->guard(fn () => app(Messenger::class)->delete($this->me(), $message));
    }

    public function startReport(int $messageId): void
    {
        $this->reporting = $messageId;
        $this->reportReason = 'spam';
    }

    public function sendReport(): void
    {
        if ($this->reporting === null) {
            return;
        }
        $message = Message::query()->whereKey($this->reporting)->where('conversation_id', $this->conversationId)->firstOrFail();
        $this->guard(fn () => app(Messenger::class)->report($this->me(), $message, $this->reportReason));
        $this->reporting = null;
        session()->flash('fw-toast', __('forumwright::messages.reported'));
    }

    public function accept(): void
    {
        $this->guard(fn () => app(Messenger::class)->accept($this->me(), $this->current()));
        $this->tab = 'all';
    }

    public function decline(): void
    {
        app(Messenger::class)->leave($this->me(), $this->current());
        $this->conversationId = null;
    }

    public function leave(): void
    {
        app(Messenger::class)->leave($this->me(), $this->current());
        $this->conversationId = null;
        session()->flash('fw-toast', __('forumwright::messages.left'));
    }

    public function toggleMute(): void
    {
        app(Messenger::class)->toggleMute($this->me(), $this->current());
    }

    /** Block the other person in a one-to-one (and, from a request, report their first message). */
    public function blockOther(bool $andReport = false): void
    {
        $conversation = $this->current();
        $messenger = app(Messenger::class);
        $other = $messenger->others($conversation, $this->me())->first()?->user;
        if ($conversation->is_group || $other === null) {
            return;
        }
        if ($andReport) {
            $first = Message::query()->where('conversation_id', $conversation->id)->where('user_id', $other->id)->orderBy('id')->first();
            if ($first) {
                $messenger->report($this->me(), $first, 'spam');
            }
        }
        app(Blocks::class)->block($this->me(), $other);
        $this->dispatch('fw-blocked');
        $messenger->leave($this->me(), $conversation);
        $this->conversationId = null;
        session()->flash('fw-toast', __('forumwright::messages.blocked', ['name' => $other->display_name]));
    }

    public function olderMessages(): void
    {
        $this->show = min(500, $this->show + 50);
    }

    public function render(): View
    {
        $me = $this->me();
        $messenger = app(Messenger::class);
        $inbox = $messenger->inbox($me, $this->tab);
        $requests = $messenger->requestCount($me);

        $current = null;
        $thread = collect();
        $others = collect();
        $typing = [];
        $seen = [];
        $state = null;
        $replying = null;
        $muted = false;
        if ($this->conversationId) {
            $current = Conversation::query()->find($this->conversationId);
            $mine = $current ? $messenger->participant($me, $current) : null;
            if ($current === null || $mine === null || $mine->state === Participant::LEFT) {
                $this->conversationId = null;
                $current = null;
            } else {
                $state = $mine->state;
                $muted = $mine->muted;
                $others = $messenger->others($current, $me);
                $thread = $messenger->messages($current, null, $this->show);
                if ($state === Participant::ACTIVE) {
                    $messenger->markRead($me, $current);
                    $typing = $messenger->typingNames($current, $others);
                    $seen = $messenger->seenBy($me, $current, $others);
                    app(Embeds::class)->primeMessages($thread);
                }
                $replying = $this->replyTo ? $thread->firstWhere('id', $this->replyTo) : null;
            }
        }

        $recipients = $this->to === [] ? collect() : User::query()->whereIn('id', $this->to)->get(['id', 'handle', 'display_name', 'avatar_path']);
        $found = collect();
        $term = trim(ltrim($this->search, '@'));
        if ($this->composing && mb_strlen($term) >= 2) {
            $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $found = self::findable()
                ->where('id', '!=', $me->id)->whereNotIn('id', $this->to)
                ->where(fn ($q) => $q->whereLike('handle', mb_strtolower($like))->orWhereLike('display_name', $like))
                ->orderBy('handle')->limit(6)->get(['id', 'handle', 'display_name', 'avatar_path', 'fed_remote_actor_id', 'messages_from', 'anonymized_at', 'suspended_at', 'email_verified_at']);
            $found = $found->map(fn (User $u) => ['user' => $u, 'why' => $messenger->whyNot($me, $u)]);
        }

        return view('forumwright::livewire.messages', [
            'me' => $me, 'inbox' => $inbox, 'requests' => $requests, 'current' => $current, 'thread' => $thread,
            'others' => $others, 'typing' => $typing, 'seen' => $seen, 'state' => $state, 'muted' => $muted,
            'replying' => $replying, 'recipients' => $recipients, 'found' => $found,
            'canSend' => $me->can('message.send'), 'whyNot' => $me->can('message.send') ? null : app(NotYet::class)->say($me, 'message.send'), 'reactions' => Messenger::REACTIONS,
        ]);
    }

    private function current(): Conversation
    {
        return Conversation::query()->findOrFail((int) $this->conversationId);
    }

    private function resetComposer(): void
    {
        $this->draft = '';
        $this->replyTo = null;
        $this->picture = null;
        $this->reporting = null;
        $this->resetErrorBag();
    }

    private function guard(\Closure $do): void
    {
        try {
            $do();
        } catch (AuthorizationException $e) {
            $this->addError('draft', $e->getMessage());
        }
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
