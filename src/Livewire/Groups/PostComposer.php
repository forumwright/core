<?php

namespace Forumwright\Livewire\Groups;

use Forumwright\Groups\PostImages;
use Forumwright\Groups\Posting;
use Forumwright\Livewire\Concerns\DraftsPoll;
use Forumwright\Livewire\Concerns\OrdersPhotos;
use Forumwright\Livewire\TakesUploads;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Moderation\BotTrap;
use Forumwright\Support\Drafts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** "Share something" or "Start a thread", with up to four photos. */
final class PostComposer extends Component
{
    use DraftsPoll;
    use OrdersPhotos;
    use TakesUploads;

    #[Locked]
    public int $groupId;

    public bool $open = false;

    public string $kind = 'post';

    public string $title = '';

    public string $body = '';

    public string $flair = '';

    /** Left empty by people; bots fill every field (BotTrap). */
    public string $website = '';

    /** Which of the browser's drafts this is (Support\Drafts). */
    public string $ticket = '';

    #[Locked]
    public int $startedAt = 0;

    public function mount(Group $group): void
    {
        $this->startedAt = now()->getTimestamp();
        $this->groupId = $group->id;
    }

    public function start(string $kind): void
    {
        $this->kind = $kind === 'thread' ? 'thread' : 'post';
        $this->flair = $kind === 'question' ? 'question' : '';
        if ($kind === 'question') {
            $this->kind = 'thread';
        }
        $this->open = true;
    }

    public function submit(Posting $posting): mixed
    {
        if (! BotTrap::passes($this->website, $this->startedAt)) {
            throw ValidationException::withMessages(['body' => __('forumwright::auth.try_again')]);
        }
        $this->startedAt = now()->getTimestamp();
        $this->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:'.(Posting::MAX_BODY * 2)],
            'photos' => ['array', 'max:'.PostImages::MAX_PER_POST],
            'photos.*' => ['image', 'max:12288'],
        ]);
        $this->checkPoll();
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        $group = Group::query()->findOrFail($this->groupId);
        try {
            $post = $posting->post($me, $group, $this->kind, $this->kind === 'thread' ? $this->title : null, $this->body, $this->flair ?: null, array_values($this->photos), $this->pollWords());
        } catch (AuthorizationException $e) {
            $this->addError('body', $e->getMessage() ?: __('forumwright::groups.cannot_post'));

            return null;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(in_array($field, ['title', 'photos', 'pollQuestion'], true) ? $field : 'body', $messages[0]);
            }

            return null;
        }
        $this->attachPoll($post);
        $post->setRelation('group', $group);
        Drafts::arrived($this->ticket);

        return $this->redirect($post->isThread() ? $post->url() : $group->url().'?sort=new', navigate: false);
    }

    public function render(): View
    {
        return view('forumwright::livewire.groups.post-composer', ['flairs' => Post::FLAIRS]);
    }
}
