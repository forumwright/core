<?php

namespace Forumwright\Livewire\Discussions;

use Forumwright\Forum\TagAccess;
use Forumwright\Groups\PostImages;
use Forumwright\Groups\Posting;
use Forumwright\Knowledge\Articles;
use Forumwright\Livewire\Concerns\DraftsPoll;
use Forumwright\Livewire\Concerns\OrdersPhotos;
use Forumwright\Livewire\TakesUploads;
use Forumwright\Models\KbArticle;
use Forumwright\Models\Prefix;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Moderation\BotTrap;
use Forumwright\Networks\Answers;
use Forumwright\Networks\Networks;
use Forumwright\Support\Drafts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Start a discussion: a title with an optional prefix, a main tag and up to three more, the editor, photos. */
#[Layout('forumwright::layouts.app', ['wide' => true])]
#[Title('Start a discussion')]
final class StartDiscussion extends Component
{
    use DraftsPoll;
    use OrdersPhotos;
    use TakesUploads;

    #[Url(as: 'tag', except: '')]
    public string $tagSlug = '';

    public ?int $primaryTagId = null;

    /** @var list<int> */
    public array $moreTagIds = [];

    public ?int $prefixId = null;

    public string $title = '';

    public string $body = '';

    /** @var array<string, bool> networks they ticked or unticked; the rest as they usually go */
    public array $picked = [];

    /** Left empty by people; bots fill every field (BotTrap). */
    public string $website = '';

    /** Which of the browser's drafts this is (Support\Drafts). */
    public string $ticket = '';

    #[Locked]
    public int $startedAt = 0;

    public function mount(TagAccess $tags): void
    {
        $this->startedAt = now()->getTimestamp();
        $startable = $this->startable($tags);
        // "Ask about this article": the question starts with a link to it.
        $asked = (int) request()->query('article', '0');
        $about = $asked > 0 ? KbArticle::query()->find($asked) : null;
        if ($about !== null && app(Articles::class)->canRead($this->viewer(), $about)) {
            $this->body = '<p>'.e(__('forumwright::knowledge.about')).' <a href="'.e($about->url()).'">'.e($about->title).'</a></p><p></p>';
        }
        $wanted = $startable->first(fn (Tag $t) => $t->slug === $this->tagSlug);
        $this->primaryTagId = $wanted !== null ? $wanted->id : ($startable->count() === 1 ? $startable->first()?->id : null);
    }

    private function viewer(): ?User
    {
        return auth()->user() instanceof User ? auth()->user() : null;
    }

    public function pickTag(int $id): void
    {
        $this->primaryTagId = $id;
        $this->moreTagIds = array_values(array_diff($this->moreTagIds, [$id]));
        // A prefix that isn't allowed in the new tag comes off.
        if ($this->prefixId !== null && ($p = Prefix::query()->find($this->prefixId)) !== null && ! $p->allowsTag($id)) {
            $this->prefixId = null;
        }
    }

    public function toggleMore(int $id): void
    {
        if (in_array($id, $this->moreTagIds, true)) {
            $this->moreTagIds = array_values(array_diff($this->moreTagIds, [$id]));
        } elseif ($id !== $this->primaryTagId && count($this->moreTagIds) < Posting::MAX_TAGS - 1) {
            $this->moreTagIds[] = $id;
        }
    }

    public function pickPrefix(?int $id): void
    {
        $this->prefixId = $this->prefixId === $id ? null : $id;
    }

    public function sendTo(string $network, bool $on): void
    {
        if (isset(Networks::ALL[$network])) {
            $this->picked[$network] = $on;
        }
    }

    /** The one-time answer, for every connected network they weren't asked about yet. */
    public function shareMine(bool $yes, Answers $answers): void
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        $asked = $this->asking($me);
        $answers->save($me, $asked, $yes);
        $this->picked = array_diff_key($this->picked, array_flip($asked));
    }

    /** @return list<string> Bluesky asks where people answer: that's what would go there in their name */
    private function asking(User $me): array
    {
        return array_values(array_diff(app(Answers::class)->open($me), ['bluesky']));
    }

    /** @return list<array{key: string, name: string, on: bool, ask: bool}> */
    private function goes(User $me, ?Tag $tag): array
    {
        return array_map(fn (array $n) => ['on' => $this->picked[$n['key']] ?? $n['on']] + $n, $tag === null ? [] : app(Networks::class)->choices($me, $tag));
    }

    public function submit(Posting $posting, TagAccess $tags): mixed
    {
        if (! BotTrap::passes($this->website, $this->startedAt)) {
            throw ValidationException::withMessages(['body' => __('forumwright::auth.try_again')]);
        }
        $this->startedAt = now()->getTimestamp();
        $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:'.(Posting::MAX_BODY * 2)],
            'primaryTagId' => ['required', 'integer'],
            'photos' => ['array', 'max:'.PostImages::MAX_PER_POST],
            'photos.*' => ['image', 'max:12288'],
        ], ['primaryTagId.required' => __('forumwright::discussions.pick_tag')]);
        $this->checkPoll();
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        $primary = $tags->all()->get((int) $this->primaryTagId);
        if ($primary === null) {
            $this->addError('primaryTagId', __('forumwright::discussions.pick_tag'));

            return null;
        }
        $goes = $this->goes($me, $primary);
        try {
            $keep = app(Networks::class)->decided($me, array_column($goes, 'key'), array_column(array_filter($goes, fn (array $n) => $n['on']), 'key'));
            $post = $posting->discuss($me, $primary, $this->moreTagIds, $this->title, $this->body, $this->prefixId ? Prefix::query()->find($this->prefixId) : null, array_values($this->photos), keepFrom: $keep, poll: $this->pollWords());
        } catch (AuthorizationException $e) {
            $this->addError('primaryTagId', $e->getMessage() ?: __('forumwright::discussions.cannot_start'));

            return null;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(in_array($field, ['title', 'photos', 'prefix', 'pollQuestion'], true) ? $field : 'body', $messages[0]);
            }

            return null;
        }

        $this->attachPoll($post);
        Drafts::arrived($this->ticket);

        return $this->redirect($post->url(), navigate: false);
    }

    public function render(TagAccess $tags): View
    {
        $startable = $this->startable($tags);
        $me = auth()->user();
        $primary = $this->primaryTagId ? $startable->firstWhere('id', $this->primaryTagId) : null;
        $prefixes = Prefix::query()->orderBy('position')->orderBy('label')->get()
            ->filter(fn (Prefix $p) => ! $p->marks_solved && ($primary === null || $p->allowsTag($primary->id))
                && (! $p->staff_only || ($primary !== null && $me instanceof User && $tags->canModerate($me, $primary))))
            ->values();

        $visible = $tags->visible($me instanceof User ? $me : null);

        return view('forumwright::livewire.discussions.start', [
            'goes' => $me instanceof User ? $this->goes($me, $primary) : [], 'asking' => $me instanceof User ? $this->asking($me) : [],
            'startable' => $startable, 'primary' => $primary, 'prefixes' => $prefixes, 'me' => $me,
            'visible' => $visible, 'locked' => $visible->reject(fn (Tag $t) => $startable->has($t->id) || $t->moving_to !== null),
        ]);
    }

    /** @return Collection<int, Tag> the tags this member may start discussions in */
    private function startable(TagAccess $tags): Collection
    {
        $me = auth()->user();

        return $me instanceof User ? $tags->visible($me)->filter(fn (Tag $t) => $tags->canStart($me, $t)) : collect();
    }
}
