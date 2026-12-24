<?php

namespace Forumwright\Livewire;

use Closure;
use Forumwright\Access\PlaceLevels;
use Forumwright\Knowledge\Articles;
use Forumwright\Knowledge\Checked;
use Forumwright\Knowledge\Conflict;
use Forumwright\Knowledge\Sections;
use Forumwright\Knowledge\Writing;
use Forumwright\Models\KbArticle;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Writing an article. The draft saves itself while someone types; what readers see changes only with Publish. When two
 * people have it open, the second one to save is told, and nothing of either is lost.
 */
#[Layout('forumwright::layouts.app', ['wide' => true, 'noindex' => true])]
final class WriteArticle extends Component
{
    #[Locked]
    public ?int $articleId = null;

    /** The number of the save this page last saw. */
    #[Locked]
    public int $rev = 0;

    public string $title = '';

    public string $summary = '';

    public string $body = '';

    public ?int $sectionId = null;

    public string $minutes = '';

    public string $needs = '';

    public bool $checked = false;

    /** Who saved it since, when someone did. */
    #[Locked]
    public ?string $conflict = null;

    /** The save that message is about: a later one gets its own message. */
    #[Locked]
    public int $theirs = 0;

    #[Locked]
    public ?string $savedAt = null;

    public function mount(Articles $articles, Writing $writing, ?int $id = null): void
    {
        $me = $this->me();
        abort_unless($articles->canWrite($me), 403);
        if ($id === null) {
            $wanted = $articles->writable($me)->firstWhere('slug', (string) request()->query('section', ''));
            $this->sectionId = $wanted !== null ? $wanted->id : ($articles->writable($me)->count() === 1 ? $articles->writable($me)->first()?->id : null);

            return;
        }
        $a = KbArticle::query()->findOrFail($id);
        abort_unless($articles->canEdit($me, $a), 404);
        $this->articleId = $a->id;
        $this->rev = $a->draft_rev;
        $this->savedAt = $a->draft_at?->toIso8601String();
        $now = $writing->current($a);
        $this->title = $now['title'];
        $this->summary = (string) $now['summary'];
        $this->body = $now['body'];
        $this->sectionId = $now['section_id'];
        $this->minutes = (string) ($now['minutes'] ?? '');
        $this->needs = (string) $now['needs'];
    }

    /** Called while someone types. A new article is made with its first words, once it has a section. */
    public function autosave(): bool
    {
        if ($this->conflict !== null || $this->sectionId === null || (trim($this->title) === '' && trim(strip_tags($this->body)) === '' && $this->articleId === null)) {
            return false;
        }

        return $this->store();
    }

    public function preview(): mixed
    {
        if ($this->ready() && $this->store() && $this->articleId !== null) {
            return $this->redirect(route('forumwright.kb.article', ['article' => $this->articleId, 'preview' => 1]));
        }

        return null;
    }

    public function publish(Writing $writing): mixed
    {
        if (! $this->ready() || ! $this->store()) {
            return null;
        }
        $a = $this->article();
        if (! $this->unlessSaved(fn () => $writing->publish($this->me(), $a, $this->checked))) {
            return null;
        }
        session()->flash('status', __('forumwright::knowledge.published'));

        return $this->redirect($a->url());
    }

    /** Mine goes over theirs: theirs was only a draft, and this is what the writer chose. */
    public function keepMine(): void
    {
        $this->rev = $this->theirs;
        $this->conflict = null;
        $this->store();
    }

    public function restore(Writing $writing, int $number): mixed
    {
        $a = $this->article();

        return $this->unlessSaved(fn () => $writing->restore($this->me(), $a, $number)) ? $this->redirect(route('forumwright.kb.edit', $a->id)) : null;
    }

    public function discard(Writing $writing): mixed
    {
        $a = $this->article();

        return $this->unlessSaved(fn () => $writing->discard($this->me(), $a)) ? $this->redirect($a->url()) : null;
    }

    public function confirm(Writing $writing): void
    {
        $writing->confirm($this->me(), $this->article());
    }

    public function takeDown(Writing $writing): mixed
    {
        $a = $this->article();

        return $this->unlessSaved(fn () => $writing->takeDown($this->me(), $a)) ? $this->redirect(route('forumwright.kb.edit', $a->id)) : null;
    }

    public function delete(Writing $writing): mixed
    {
        $writing->delete($this->me(), $this->article());

        return $this->redirect(route('forumwright.kb'));
    }

    public function render(Articles $articles, Writing $writing, Checked $checked, Sections $sections): View
    {
        $me = $this->me();
        $a = $this->articleId === null ? null : KbArticle::query()->with('author:id,handle,display_name,avatar_path')->find($this->articleId);
        $open = $articles->writable($me);
        $section = $this->sectionId === null ? null : $open->get($this->sectionId);

        return view('forumwright::livewire.write-article', [
            'article' => $a, 'sections' => $open, 'section' => $section, 'readers' => $section === null ? null : ($sections->readers()[$section->id] ?? PlaceLevels::EVERYONE),
            'version' => $checked->current(), 'author' => $a === null ? $me : $a->author, 'canDelete' => $a !== null && $writing->canDelete($me, $a),
            'versions' => $a === null ? collect() : $writing->versions($me, $a)->with('author:id,display_name')->limit(Writing::VERSIONS)->get(['id', 'article_id', 'number', 'user_id', 'checked_version', 'created_at']),
        ])->title($this->title !== '' ? $this->title : __('forumwright::knowledge.new_article'));
    }

    private function ready(): bool
    {
        $this->resetErrorBag();
        if ($this->sectionId === null) {
            $this->addError('section', __('forumwright::knowledge.needs_section'));
        }
        if (trim($this->title) === '') {
            $this->addError('title', __('forumwright::knowledge.needs_title'));
        }
        if (trim(strip_tags($this->body, '<img>')) === '') {
            $this->addError('body', __('forumwright::knowledge.needs_text'));
        }

        return $this->getErrorBag()->isEmpty();
    }

    private function store(): bool
    {
        $text = ['title' => $this->title, 'summary' => $this->summary, 'body' => $this->body, 'section_id' => $this->sectionId, 'minutes' => $this->minutes, 'needs' => $this->needs];
        $writing = app(Writing::class);
        if ($this->articleId === null) {
            $a = $writing->start($this->me(), $text);
            $this->articleId = $a->id;
            $this->js('history.replaceState(history.state, "", '.json_encode(route('forumwright.kb.edit', $a->id)).')');
        } else {
            $a = $this->article();
            if (! $this->unlessSaved(fn () => $writing->save($this->me(), $a, $text, $this->rev))) {
                return false;
            }
        }
        $this->rev = $a->draft_rev;
        $this->savedAt = $a->draft_at?->toIso8601String();

        return true;
    }

    /** False, and a message about who, when someone saved the article since this page last saw it. */
    private function unlessSaved(Closure $do): bool
    {
        try {
            $do();

            return true;
        } catch (Conflict) {
            $now = KbArticle::query()->findOrFail($this->articleId, ['id', 'draft_rev', 'draft_by']);
            $by = User::query()->find($now->draft_by);
            $this->theirs = $now->draft_rev;
            $this->conflict = $by?->id === auth()->id() ? '' : ($by->display_name ?? __('forumwright::knowledge.someone'));

            return false;
        }
    }

    /** The article as this page last saw it: its rev is ours, so a change someone made since is noticed. */
    private function article(): KbArticle
    {
        return KbArticle::query()->findOrFail($this->articleId)->forceFill(['draft_rev' => $this->rev])->syncOriginalAttribute('draft_rev');
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
