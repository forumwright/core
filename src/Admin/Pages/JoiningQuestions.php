<?php

namespace Forumwright\Admin\Pages;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Hero;
use Forumwright\Door\Door;
use Forumwright\Joining\Answers;
use Forumwright\Joining\Questions;
use Forumwright\Models\Page as BuiltPage;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Pages\Renderer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * What the owner asks people who join: the second half of "Who gets in". Everything saved is read from the settings each
 * time; only the one question being written is held here, and nobody is asked it before "Done".
 *
 * @phpstan-import-type Question from Questions
 */
final class JoiningQuestions extends Page
{
    protected string $view = 'forumwright::admin.joining-questions';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Who gets in';

    protected static ?string $slug = 'who-gets-in/questions';

    /** What a new question of each kind begins with: something to change is easier than an empty field. */
    private const FIRST = [
        'long' => ['text' => 'Why do you want to join?', 'help' => 'Two sentences are plenty.'],
        'short' => ['text' => 'Where are you from?'],
        'one' => ['text' => 'Where did you hear about us?', 'options' => ['From a friend', 'A search', 'Social media', 'Somewhere else']],
        'many' => ['text' => 'What interests you?', 'options' => ['Reading along', 'Asking questions', 'Meeting people']],
        'tick' => ['text' => 'I’ve read the house rules', 'required' => true],
    ];

    /** Kind => icon, name, what it's good for. */
    public const KINDS = [
        'long' => ['bars-3-bottom-left', 'A long answer', 'A few sentences'], 'short' => ['pencil', 'A short answer', 'One line'],
        'one' => ['stop-circle', 'Pick one', 'From your list'], 'many' => ['queue-list', 'Pick several', 'From your list'], 'tick' => ['check-circle', 'A box to tick', 'With a link, if you like'],
    ];

    private const ELSEWHERE = 'else';

    /** @var array<mixed>|null the question being written. Read through draft(), saved through Questions, which takes nothing it doesn't know */
    public ?array $draft = null;

    #[Locked]
    public bool $adding = false;

    /** @var array{q: array<mixed>, at: int}|null deleted a moment ago */
    #[Locked]
    public ?array $gone = null;

    /** For screen readers: where a question went. */
    #[Locked]
    public string $said = '';

    public static function canAccess(): bool
    {
        return WhoGetsIn::canAccess();
    }

    public function toggle(): void
    {
        $q = $this->questions();
        $on = ! $q->on();
        $q->save($q->all(), $on);
        $this->log($on ? 'joining.on' : 'joining.off');
        Notification::make()->title($on ? ($q->all() === [] ? 'On, once you write a question.' : 'People who join are asked from now on.') : 'Nobody is asked anymore. Your questions stay here.')->success()->send();
    }

    public function add(): void
    {
        $this->questions();
        [$this->adding, $this->draft, $this->gone] = [true, null, null];
    }

    public function start(string $kind): void
    {
        $q = $this->questions();
        if (! isset(self::FIRST[$kind]) || count($q->all()) >= Questions::MOST) {
            return;
        }
        $this->adding = false;
        $this->resetErrorBag();
        $this->draft = self::FIRST[$kind] + ['id' => Questions::id(), 'kind' => $kind, 'help' => '', 'required' => false, 'options' => [], 'words' => '', 'to' => '', 'address' => ''];
    }

    public function edit(string $id): void
    {
        $q = $this->find($id);
        $this->resetErrorBag();
        [$this->adding, $this->gone] = [false, null];
        if ($q === null || ($this->draft['id'] ?? null) === $id) {
            $this->draft = null;

            return;
        }
        $to = $q['link']['to'] ?? '';
        $page = $this->pages()->first(fn (BuiltPage $p): bool => $this->path($p) === $to);
        $this->draft = ['words' => $q['link']['words'] ?? '', 'to' => $page !== null ? (string) $page->id : ($to === '' ? '' : self::ELSEWHERE), 'address' => $page === null ? $to : ''] + $q;
        unset($this->draft['link']);
    }

    public function cancel(): void
    {
        $this->questions();
        $id = $this->text('id');
        $this->draft = null;
        $this->resetErrorBag();
        $this->dispatch('fw-ask-focus', where: ['open-'.$id, 'fwq-add']);
    }

    public function addOption(): void
    {
        $this->questions();
        $o = $this->options();
        if ($this->draft !== null && count($o) < Questions::MOST_OPTIONS) {
            $this->draft['options'] = [...$o, ''];
            $this->dispatch('fw-ask-focus', where: ['fwq-option-'.count($o)]);
        }
    }

    public function removeOption(int $i): void
    {
        $this->questions();
        $o = $this->options();
        if ($this->draft !== null && count($o) > Questions::LEAST_OPTIONS) {
            unset($o[$i]);
            $this->draft['options'] = array_values($o);
            $this->dispatch('fw-ask-focus', where: ['fwq-option-'.max(0, $i - 1)]);
        }
    }

    public function done(): void
    {
        $questions = $this->questions();
        if ($this->draft === null) {
            return;
        }
        $this->resetErrorBag();
        $kind = $this->text('kind');
        $picks = in_array($kind, ['one', 'many'], true);
        $options = array_unique(array_filter(array_map(Questions::words(...), $this->options()), fn (string $o): bool => $o !== ''));
        $to = $this->text('to');
        $words = $to === '' ? '' : $this->text('words'); // "No link" hides that field
        $address = match (true) {
            $to === '' => '',
            $to === self::ELSEWHERE => $this->text('address'),
            default => ($p = $this->pages()->find((int) $to)) === null ? '' : $this->path($p),
        };
        if (Questions::words($this->text('text')) === '') {
            $this->addError('text', 'Write your question first.');
        }
        if ($picks && count($options) < Questions::LEAST_OPTIONS) {
            $this->addError('options', 'Give them at least two to pick from.');
        }
        if ($kind === 'tick' && $to !== '' && $words === '') {
            $this->addError('words', 'What should the link say?');
        }
        if ($kind === 'tick' && $words !== '' && $address === '') {
            $this->addError($to === self::ELSEWHERE ? 'address' : 'to', 'Where should the link lead?');
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            $this->dispatch('fw-ask-focus', where: ['.fwq-ed [aria-invalid=true]']);

            return;
        }
        $new = ['id' => $this->text('id'), 'kind' => $kind, 'text' => $this->text('text'), 'help' => $this->text('help'), 'required' => ($this->draft['required'] ?? false) === true, 'options' => array_values($options), 'link' => ['words' => $words, 'to' => $address]];
        $one = Questions::clean([$new]);
        if ($one === [] || ($words !== '' && $kind === 'tick' && $one[0]['link'] === null)) {
            $this->addError('address', 'Begin it with https:// or, for a page here, with a slash.');
            $this->dispatch('fw-ask-focus', where: ['.fwq-ed [aria-invalid=true]']);

            return;
        }
        $all = $questions->all();
        $first = $all === [];
        $at = array_search($one[0]['id'], array_column($all, 'id'), true);
        if ($at === false && count($all) >= Questions::MOST) {
            $this->draft = null; // the fifth was written in another window

            return;
        }
        $at === false ? $all[] = $one[0] : $all[$at] = $one[0];
        $questions->save($all, $first || $questions->on());
        $this->log('joining.change');
        $this->draft = null;
        $this->dispatch('fw-ask-focus', where: ['open-'.$one[0]['id']]);
        Notification::make()->title($questions->on() ? 'Saved. People who join are asked this from now on.' : 'Saved. Nobody is asked while this is off.')->success()->send();
    }

    public function require(string $id): void
    {
        $this->change($id, fn (array $q): array => ['required' => ! $q['required']] + $q);
    }

    public function move(string $id, int $by): void
    {
        $questions = $this->questions();
        $all = $questions->all();
        $at = array_search($id, array_column($all, 'id'), true);
        $to = $at === false ? null : $at + ($by < 0 ? -1 : 1);
        if ($at === false || ! isset($all[$to])) {
            return;
        }
        [$all[$at], $all[$to]] = [$all[$to], $all[$at]];
        $questions->save($all, $questions->on());
        $this->log('joining.change');
        $this->said = '“'.$all[$to]['text'].'” is now '.($to + 1).' of '.count($all).'.';
        $this->dispatch('fw-ask-focus', where: [($by < 0 ? 'up-' : 'down-').$id, ($by < 0 ? 'down-' : 'up-').$id]);
    }

    public function drop(string $id): void
    {
        $questions = $this->questions();
        $all = $questions->all();
        $at = array_search($id, array_column($all, 'id'), true);
        $this->draft = null;
        $this->resetErrorBag();
        if ($at === false) {
            return; // it was never saved
        }
        $this->gone = ['q' => $all[$at], 'at' => $at];
        unset($all[$at]);
        $questions->save(array_values($all), $questions->on());
        $this->log('joining.change');
        $this->dispatch('fw-ask-focus', where: ['fwq-undo']);
    }

    public function undo(): void
    {
        $questions = $this->questions();
        $all = $questions->all();
        if ($this->gone !== null && count($all) < Questions::MOST) {
            array_splice($all, $this->gone['at'], 0, [$this->gone['q']]);
            $questions->save($all, $questions->on());
            $this->log('joining.change');
            $this->dispatch('fw-ask-focus', where: ['open-'.($this->gone['q']['id'] ?? '')]);
        }
        $this->gone = null;
    }

    /** The community is closed, and the page a question leads to is behind the door as well. */
    public function openPage(int $id): void
    {
        $this->questions();
        $page = $this->pages()->find($id);
        if ($page !== null) {
            $page->forceFill(['open_when_closed' => true])->saveQuietly();
            app(Renderer::class)->forget();
            app(AuditLog::class)->record($this->me(), 'door.show', 'page', $page->id, ['title' => (string) $page->title]);
            Notification::make()->title('Strangers can read “'.$page->title.'” now.')->success()->send();
        }
    }

    /** Every button comes by here first. */
    private function questions(): Questions
    {
        abort_unless(self::canAccess(), 403);

        return app(Questions::class);
    }

    /** @return Question|null */
    private function find(string $id): ?array
    {
        return array_column($this->questions()->all(), null, 'id')[$id] ?? null;
    }

    /** @param \Closure(Question): array<mixed> $how */
    private function change(string $id, \Closure $how): void
    {
        $questions = $this->questions();
        $questions->save(array_map(fn (array $q): array => $q['id'] === $id ? $how($q) : $q, $questions->all()), $questions->on());
        $this->log('joining.change');
    }

    private function text(string $key): string
    {
        $v = $this->draft[$key] ?? '';

        return is_string($v) || is_int($v) ? (string) $v : '';
    }

    /** @return list<string> */
    private function options(): array
    {
        $o = $this->draft['options'] ?? [];

        return array_slice(array_map(fn (mixed $v): string => is_string($v) ? mb_substr($v, 0, Questions::OPTION) : '', is_array($o) ? array_values($o) : []), 0, Questions::MOST_OPTIONS);
    }

    /** That it changed, and never the words. Somebody who moves and rewrites for ten minutes is one line. */
    private function log(string $action): void
    {
        $me = $this->me();
        if ($action !== 'joining.change' || ! DB::table('audit_log')->where('actor_id', $me?->id)->where('action', $action)->where('created_at', '>', now()->subMinutes(10))->exists()) {
            app(AuditLog::class)->record($me, $action);
        }
    }

    private function me(): ?User
    {
        $me = auth()->user();

        return $me instanceof User ? $me : null;
    }

    /** @return Collection<int, BuiltPage> the live pages a link can lead to */
    private function pages(): Collection
    {
        return once(fn () => app(Pages::class)->open()->where('kind', 'page')->orderBy('title')->limit(100)->get(['id', 'title', 'slug', 'open_when_closed']));
    }

    private function path(BuiltPage $p): string
    {
        return route('forumwright.pages.show', $p->slug, false);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $questions = app(Questions::class);
        [$all, $on] = [$questions->all(), $questions->on()];
        $ticks = $this->text('kind') === 'tick' || array_filter($all, fn (array $q): bool => $q['link'] !== null) !== [];
        $pages = $ticks ? $this->pages() : new Collection;
        $closed = app(Door::class)->closed();
        $draft = $this->shown();
        $seen = $all;
        if ($draft !== null) {
            $at = array_search($draft['id'], array_column($all, 'id'), true);
            $at === false ? $seen[] = $draft : $seen[$at] = $draft;
        }

        return [
            'hero' => $this->hero($all, $on), 'all' => $all, 'on' => $on, 'seen' => $on || $draft !== null ? $seen : [], 'editing' => $draft, 'fresh' => $draft !== null && ! in_array($draft['id'], array_column($all, 'id'), true),
            'pages' => $pages, 'behind' => $closed ? $pages->where('open_when_closed', false)->keyBy(fn (BuiltPage $p): string => $this->path($p)) : new Collection,
        ];
    }

    /** @return Question|null the one being written, as the form would show it right now */
    private function shown(): ?array
    {
        $kind = $this->text('kind');
        if ($this->draft === null || ! isset(Questions::KINDS[$kind])) {
            return null;
        }
        $line = fn (string $key, int $most): string => mb_substr(Questions::words($this->text($key)), 0, $most);

        return ['id' => $this->text('id'), 'kind' => $kind, 'text' => $line('text', Questions::TEXT) ?: 'Your question', 'help' => $line('help', Questions::TEXT), 'required' => ($this->draft['required'] ?? false) === true,
            'options' => in_array($kind, ['one', 'many'], true) ? array_map(fn (string $o): string => trim($o) === '' ? '…' : $o, $this->options()) : [], 'link' => $kind === 'tick' && $line('words', Questions::LINK) !== '' ? ['words' => $line('words', Questions::LINK), 'to' => '#'] : null];
    }

    /** @param list<Question> $all */
    private function hero(array $all, bool $on): Hero
    {
        $n = count($all);
        $asks = $on && $n > 0;
        $waits = (int) Hero::number(fn () => User::query()->waiting()->count());
        $came = (int) Hero::number(fn () => app(Answers::class)->since(now()->subDays(30)));

        return new Hero($asks ? 'people' : 'idle', 'chat-bubble-left-right',
            $asks ? 'You ask '.Str::lcfirst(trans_choice('forumwright::joining.questions', $n)) : ($n > 0 ? 'Nobody is asked right now' : 'Ask before you let somebody in'),
            $asks ? 'People answer when they make an account. You read it before you say yes.' : ($n > 0 ? 'The form is the same as always. Your questions stay here until you want them.' : 'Up to five questions on the sign-up form. Only your team reads the answers.'),
            $asks ? ['ok', 'Asked when somebody joins'] : ['off', $n > 0 ? 'Off' : 'None yet'],
            [['v' => (string) $n, 't' => 'of '.Questions::MOST.' questions', 'p' => (int) round($n / Questions::MOST * 100)], ['v' => Hero::short($waits), 'c' => $waits > 0 ? 'wait' : 'off', 't' => $waits === 1 ? 'waits for your yes' : 'wait for your yes'], ['v' => Hero::short($came), 'c' => $came > 0 ? 'ok' : 'off', 't' => 'answered in 30 days']]);
    }
}
