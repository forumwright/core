<?php

namespace Forumwright\Livewire\Concerns;

use Forumwright\Models\Poll;
use Forumwright\Models\Post;
use Forumwright\Polls\Polls;
use Illuminate\Validation\ValidationException;

/** "Add a poll" in a composer: the question, 2 to 10 options, one or more choices, when it ends, who voted shown or not. */
trait DraftsPoll
{
    public bool $pollOn = false;

    public string $pollQuestion = '';

    /** @var list<string> */
    public array $pollOptions = ['', ''];

    public bool $pollMultiple = false;

    public int $pollMax = 2;

    public string $pollEnds = '';

    public bool $pollPublic = false;

    public function togglePoll(): void
    {
        $this->pollOn = ! $this->pollOn;
        $this->resetErrorBag(['pollQuestion', 'pollOptions']);
    }

    public function addPollOption(): void
    {
        if (count($this->pollOptions) < Poll::MAX_OPTIONS) {
            $this->pollOptions[] = '';
        }
    }

    public function removePollOption(int $i): void
    {
        if (count($this->pollOptions) > 2) {
            unset($this->pollOptions[$i]);
            $this->pollOptions = array_values($this->pollOptions);
        }
    }

    /** Checked before the post is made, so a post never goes out with half a poll. */
    protected function checkPoll(): void
    {
        if (! $this->pollOn) {
            return;
        }
        $this->validate([
            'pollQuestion' => ['required', 'string', 'max:200'],
            'pollOptions' => ['array', 'max:'.Poll::MAX_OPTIONS],
            'pollOptions.*' => ['nullable', 'string', 'max:120'],
            'pollEnds' => ['in:'.implode(',', array_keys(Polls::ENDS))],
        ], [], ['pollQuestion' => __('forumwright::polls.question')]);
        $filled = array_unique(array_filter(array_map('trim', $this->pollOptions), fn ($o) => $o !== ''));
        if (count($filled) < 2) {
            throw ValidationException::withMessages(['pollOptions' => __('forumwright::polls.need_two')]);
        }
    }

    /** The poll's words, for the checks a post's own words go through. Nothing without a poll. */
    protected function pollWords(): string
    {
        return $this->pollOn ? Polls::words($this->pollQuestion, $this->pollOptions) : '';
    }

    protected function attachPoll(Post $post): void
    {
        if ($this->pollOn) {
            app(Polls::class)->create($post, [
                'question' => $this->pollQuestion, 'options' => $this->pollOptions,
                'max' => $this->pollMultiple ? max(2, $this->pollMax) : 1, 'ends' => $this->pollEnds, 'public' => $this->pollPublic,
            ]);
        }
    }
}
