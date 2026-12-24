<?php

namespace Forumwright\Livewire\Courses;

use Forumwright\Courses\Courses;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Start a course: a title and a line about it, then straight into the builder (a draft with a first module). */
#[Layout('forumwright::layouts.app')]
final class CreateCourse extends Component
{
    public string $title = '';

    public string $pitch = '';

    public function mount(Courses $courses): void
    {
        abort_unless($courses->canCreate($this->me()), 403, __('forumwright::courses.cannot_create'));
    }

    public function create(Courses $courses): mixed
    {
        $this->validate(['title' => ['required', 'string', 'min:3', 'max:120'], 'pitch' => ['nullable', 'string', 'max:300']]);
        try {
            $course = $courses->create($this->me(), ['title' => trim($this->title), 'pitch' => trim($this->pitch) ?: null]);
        } catch (AuthorizationException $e) {
            $this->addError('title', $e->getMessage());

            return null;
        }

        return $this->redirect(route('forumwright.courses.build', $course->slug), navigate: false);
    }

    public function render(): View
    {
        return view('forumwright::livewire.courses.create')->title(__('forumwright::courses.new_course'));
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
