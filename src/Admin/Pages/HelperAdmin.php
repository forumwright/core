<?php

namespace Forumwright\Admin\Pages;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Door\Door;
use Forumwright\Forum\TagAccess;
use Forumwright\Helper\Account;
use Forumwright\Helper\Client;
use Forumwright\Helper\Companies;
use Forumwright\Helper\KeyTrial;
use Forumwright\Helper\Money;
use Forumwright\Helper\Prompts;
use Forumwright\Helper\Report;
use Forumwright\Helper\Setup;
use Forumwright\Helper\Trouble;
use Forumwright\Livewire\TakesUploads;
use Forumwright\Members\Avatars;
use Forumwright\Models\HelperLook;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Admin → AI helper: what it did and what that cost, the key and the limits, where it answers, and how it talks. */
final class HelperAdmin extends Page
{
    use ChangesTheSite, TakesUploads;

    private const TABS = ['overview' => 'Overview', 'log' => 'What it did', 'places' => 'Where it answers', 'voice' => 'How it answers'];

    private const FILTERS = ['' => null, 'answered' => Report::ANSWERED, 'person' => [HelperLook::PERSON], 'waiting' => [HelperLook::WAITING], 'alone' => Report::ALONE];

    private const WAITS = [1 => '1 minute', 15 => '15 minutes', 120 => '2 hours'];

    /** Rows at a time in "What it did". */
    private const ROWS = 30;

    protected string $view = 'forumwright::admin.helper';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $navigationLabel = 'AI helper';

    protected static ?string $title = 'AI helper';

    protected static ?string $slug = 'ai-helper';

    protected static ?int $navigationSort = 91;

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    #[Url(except: '')]
    public string $only = '';

    public int $rows = self::ROWS;

    /** @var array{month: string, member_day: string, hour: string, thread: string} */
    public array $limits = ['month' => '', 'member_day' => '', 'hour' => '', 'thread' => ''];

    public string $company = 'anthropic';

    /** Only what was just typed, and only until the button is pressed: the saved one never leaves the server. */
    public string $key = '';

    public bool $replacing = false;

    public string $name = '';

    public string $voice = '';

    /** @var TemporaryUploadedFile|null */
    public $picture = null;

    public function mount(): void
    {
        $this->fillForm();
    }

    public function getHeader(): View
    {
        return view('forumwright::admin.helper-head', ['on' => app(Setup::class)->get('on') === true]);
    }

    public function open(string $tab): void
    {
        $this->tab = isset(self::TABS[$tab]) ? $tab : 'overview';
        $this->resetErrorBag();
    }

    public function filter(string $only): void
    {
        $this->only = array_key_exists($only, self::FILTERS) ? $only : '';
        $this->rows = self::ROWS;
        $this->tab = 'log';
    }

    public function more(): void
    {
        $this->rows = min($this->rows + self::ROWS, 600);
    }

    // --- on and off, money, key -------------------------------------------------------------------------------

    public function turn(bool $on): void
    {
        $setup = app(Setup::class);
        if ($on && ($missing = $this->missing()) !== []) {
            Notification::make()->title('Not yet')->body('First: '.implode(', ', $missing).'.')->warning()->send();

            return;
        }
        if ($on && app(Account::class)->trouble() === 'gone') {
            app(Account::class)->named($setup->name());
        }
        $setup->save(['on' => $on]);
        $this->log('helper.'.($on ? 'on' : 'off'));
        $this->said($on ? $setup->name().' is on.' : $setup->name().' is off. Nothing is read or sent.');
    }

    public function saveLimits(): void
    {
        $this->ownerOnly();
        $this->limits['month'] = trim(str_replace(['$', ',', ' '], '', $this->limits['month']));
        $data = $this->validate([
            'limits.month' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:10000'], 'limits.member_day' => ['required', 'integer', 'min:1', 'max:1000'],
            'limits.hour' => ['required', 'integer', 'min:1', 'max:10000'], 'limits.thread' => ['required', 'integer', 'min:1', 'max:'.Setup::THREAD],
        ], ['limits.thread.max' => 'At most '.Setup::THREAD.', then a person takes over.'], ['limits.month' => 'amount', 'limits.member_day' => 'number', 'limits.hour' => 'number', 'limits.thread' => 'number'])['limits'];
        $setup = app(Setup::class);
        $limit = (int) round((float) $data['month'] * Money::DOLLAR);
        $changed = $limit !== $setup->limit();
        $setup->save(['limit' => $limit, 'member_day' => (int) $data['member_day'], 'hour' => (int) $data['hour'], 'thread' => (int) $data['thread']]);
        if ($changed) {
            app(Money::class)->limitChanged();
            $this->log('helper.limit', ['dollars' => $limit / Money::DOLLAR]);
        }
        $this->fillForm();
        $this->said();
    }

    public function updatedCompany(): void
    {
        $this->ownerOnly();
        $setup = app(Setup::class);
        if (! isset(Companies::ALL[$this->company])) {
            $this->company = $setup->company();
        }
        $this->key = '';
        $this->replacing = $setup->hasKey() && $this->company !== $setup->company();
        app(KeyTrial::class)->forget();
        if (! $setup->hasKey()) {
            $setup->save(['company' => $this->company, 'model' => Companies::ALL[$this->company]['pick']]);
            $this->log('helper.model', ['company' => $this->company, 'model' => $setup->model()]);
        }
    }

    public function replace(bool $yes): void
    {
        $this->ownerOnly();
        $this->replacing = $yes;
        $this->key = '';
        $this->company = app(Setup::class)->company();
        $this->resetErrorBag();
        app(KeyTrial::class)->forget();
    }

    /** Tries a new key, or the saved one. In the queue: this page never talks to the company. */
    public function tryKey(bool $new): void
    {
        $this->ownerOnly();
        $key = trim($this->key);
        $this->key = '';
        $setup = app(Setup::class);
        if ($setup->limit() === 0) {
            throw ValidationException::withMessages(['key' => 'First set the most it may cost per month. Then paste the key again.']);
        }
        if ($new && (strlen($key) < 16 || strlen($key) > 500 || preg_match('/\s/', $key) === 1)) {
            throw ValidationException::withMessages(['key' => 'That doesn’t look like a whole key.']);
        }
        if (! $new && ! $setup->hasKey()) {
            return;
        }
        $this->resetErrorBag();
        if ((app(KeyTrial::class)->now()['is'] ?? null) !== 'trying') {
            app(KeyTrial::class)->start($new && isset(Companies::ALL[$this->company]) ? $this->company : $setup->company(), $new ? $key : null);
            $this->log($new ? 'helper.key_new' : 'helper.key_test', ['company' => $this->company]);
        }
        $this->waited();
    }

    /** Asked every few seconds while a key is being tried. */
    public function waited(): void
    {
        $this->ownerOnly();
        if ((app(KeyTrial::class)->now()['is'] ?? null) === 'works') {
            $this->replacing = false;
            $this->company = app(Setup::class)->again()->company();
        }
    }

    public function removeKey(): void
    {
        $this->ownerOnly();
        app(Setup::class)->saveKey('');
        app(KeyTrial::class)->forget();
        $this->replacing = false;
        $this->log('helper.key_removed');
        $this->said('Key removed. '.app(Setup::class)->name().' is quiet until there’s a new one.');
    }

    /** After the company couldn't be reached: don't wait for the ten minutes to pass. */
    public function tryNow(): void
    {
        $this->ownerOnly();
        if ((app(Setup::class)->paused()['until'] ?? null) !== null) {
            app(Client::class)->fine();
            $this->said('It tries again with the next post.');
        }
    }

    public function pickModel(string $model): void
    {
        $this->ownerOnly();
        $setup = app(Setup::class);
        if (Companies::knows($setup->company(), $model)) {
            $setup->save(['model' => $model]);
            $this->log('helper.model', ['company' => $setup->company(), 'model' => $model]);
            $this->said();
        }
    }

    // --- where and how ----------------------------------------------------------------------------------------

    public function place(int $tag, bool $on): void
    {
        $setup = app(Setup::class);
        $open = $this->openTags();
        $places = array_values(array_filter($setup->places(), fn (int $id): bool => $id !== $tag && $open->has($id)));
        $places = $on && $open->has($tag) ? [...$places, $tag] : $places;
        $setup->save(['places' => $places]);
        $this->log('helper.places', ['tags' => $places]);
        $this->said();
    }

    public function allow(string $what, bool $on): void
    {
        if (in_array($what, ['discussions', 'outside'], true)) {
            app(Setup::class)->save([$what => $on]);
            $this->log('helper.'.$what, ['on' => $on]);
            $this->said();
        }
    }

    public function choose(string $what, string $value): void
    {
        $ok = match ($what) {
            'mode' => in_array($value, [Setup::APPROVE, Setup::POST], true),
            'who' => in_array($value, ['staff', 'admins'], true),
            'wait' => isset(self::WAITS[(int) $value]),
            default => false,
        };
        if ($ok) {
            app(Setup::class)->save([$what => $what === 'wait' ? (int) $value : $value]);
            $this->said();
        }
    }

    public function saveVoice(): void
    {
        $voice = trim((string) $this->validate(['voice' => ['nullable', 'string', 'max:6000']])['voice']);
        app(Setup::class)->save(['voice' => $voice === '' || $voice === trim(Prompts::VOICE) ? null : $voice]);
        $this->fillForm();
        $this->said();
    }

    public function defaultVoice(): void
    {
        app(Setup::class)->save(['voice' => null]);
        $this->fillForm();
        $this->said('Back to the default.');
    }

    public function saveName(): void
    {
        $name = $this->validate(['name' => ['required', 'string', 'min:2', 'max:40', 'regex:/\p{L}/u', 'not_regex:/[\r\n<>@]/']])['name'];
        app(Account::class)->named((string) $name);
        $this->fillForm();
        $this->said();
    }

    public function updatedPicture(Avatars $avatars): void
    {
        try {
            $this->validate(['picture' => ['required', 'file', 'image', 'max:'.(int) config('forumwright.avatar_max_kb', 4096)]]);
            if ($this->picture instanceof TemporaryUploadedFile) {
                $avatars->store(app(Account::class)->named(app(Setup::class)->name()), $this->picture);
                $this->said();
            }
        } finally {
            $this->picture = null;
        }
    }

    public function dropPicture(Avatars $avatars): void
    {
        if (($user = app(Account::class)->get()) !== null) {
            $avatars->remove($user);
        }
    }

    // --- what the page shows ----------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $setup = app(Setup::class);
        $report = app(Report::class);
        $company = $setup->company();
        $state = $this->state($report);
        $all = ['tabs' => self::TABS, 'state' => $state, 'helper' => $setup->name(), 'user' => app(Account::class)->get(), 'companyName' => Companies::ALL[$company]['name'], 'spent' => app(Money::class)->spent(), 'limit' => $setup->limit(), 'isOwner' => $this->isOwner()];

        return $all + match ($this->tab) {
            'log' => $this->logData($report),
            'places' => ['places' => $this->places($report), 'closed' => app(TagAccess::class)->all()->count() - $this->openTags()->count(), 'discussions' => $setup->get('discussions') === true, 'outside' => $setup->get('outside') === true],
            'voice' => ['mode' => $setup->get('mode'), 'wait' => $setup->number('wait'), 'who' => $setup->get('who'), 'waits' => self::WAITS, 'own' => $setup->get('voice') !== null],
            default => [
                'days' => $report->days(), 'trial' => app(KeyTrial::class)->now(), 'hasKey' => $setup->hasKey(), 'keyAt' => $setup->get('key_at'), 'companies' => Companies::ALL, 'companyKeyNow' => $company,
                'failures' => array_reverse(app(Client::class)->failures()), 'models' => $this->models($company), 'model' => $setup->model(), 'each' => Companies::answer($company, $setup->model()),
            ],
        };
    }

    /** @return array{list: list<array<string, mixed>>, more: bool} */
    private function logData(Report $report): array
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        $list = $report->log($me, self::FILTERS[$this->only] ?? null, $this->rows + 1);

        return ['list' => array_slice($list, 0, $this->rows), 'more' => count($list) > $this->rows];
    }

    /**
     * How it's doing: ok, setup, nowhere (it's on, but its tags are gone), off, account, key (needs the owner), away (comes
     * back by itself) or limit.
     *
     * @return array{is: string, month: array{answered: int, person: int, waiting: int, alone: int, all: int}, why: string|null, minutes: int, missed: int, today: int, missing: array<string, string>, since: int|null}
     */
    private function state(Report $report): array
    {
        $setup = app(Setup::class);
        $missing = $this->missing();
        $paused = $setup->paused();
        $limit = $report->limitReached($setup->limit());
        $is = match (true) {
            $setup->get('on') === true && array_keys($missing) === ['places'] => 'nowhere',
            $missing !== [] => 'setup',
            $setup->get('on') !== true => 'off',
            app(Account::class)->trouble() !== null => 'account',
            $paused !== null => $paused['until'] === null ? 'key' : 'away',
            $limit !== null => 'limit',
            default => 'ok',
        };
        $since = $is === 'limit' ? $limit : ($paused['at'] ?? null);
        $stopped = in_array($is, ['limit', 'key', 'away'], true);

        return ['is' => $is, 'month' => $report->month(), 'why' => $is === 'account' ? app(Account::class)->trouble() : ($paused['why'] ?? null), 'minutes' => max(1, (int) ceil((($paused['until'] ?? 0) - now()->getTimestamp()) / 60)),
            'missed' => $stopped && $since !== null ? $report->missed($since) : 0, 'today' => $stopped ? $report->answersToday() : 0, 'missing' => $missing, 'since' => $since];
    }

    /** @return array<string, string> what has to be there before it can be on */
    private function missing(): array
    {
        $setup = app(Setup::class);
        $open = $this->openTags();

        return array_filter([
            'limit' => $setup->limit() > 0 ? '' : 'set the most it may cost per month',
            'key' => $setup->hasKey() ? '' : 'save a key',
            'places' => array_filter($setup->places(), fn (int $id): bool => $open->has($id)) !== [] ? '' : 'pick where it answers',
        ]);
    }

    /** @return Collection<int, Tag> the tags everybody can open who may come in: the only ones it answers in */
    private function openTags(): Collection
    {
        return app(TagAccess::class)->visible(app(Door::class)->everyone());
    }

    /** @return list<array{id: int, name: string, in: string, color: string, on: bool, week: int}> */
    private function places(Report $report): array
    {
        $week = $report->week();
        $on = app(Setup::class)->places();
        $tags = app(TagAccess::class);

        return array_values($this->openTags()->map(fn (Tag $t): array => ['id' => $t->id, 'name' => $t->name, 'in' => implode(' › ', array_map(fn (Tag $up): string => $up->name, $tags->above(null, $t))), 'color' => $t->color, 'on' => in_array($t->id, $on, true), 'week' => $week[$t->id] ?? 0])->all());
    }

    /** @return list<array{id: string, name: string, says: string, each: int}> */
    private function models(string $company): array
    {
        $pick = Companies::ALL[$company]['pick'];
        $out = [];
        $before = true;
        foreach (Companies::ALL[$company]['models'] as $id => [$name]) {
            $before = $before && $id !== $pick;
            $out[] = ['id' => $id, 'name' => $name, 'says' => $id === $pick ? 'Our pick' : ($before ? 'For simple questions' : 'For hard questions'), 'each' => Companies::answer($company, $id)];
        }

        return $out;
    }

    /** Livewire can call any action without its button, so each one that spends money or touches the key asks. */
    private function ownerOnly(): void
    {
        abort_unless($this->isOwner(), 403);
    }

    private function isOwner(): bool
    {
        $me = auth()->user();

        return $me instanceof User && BackupsAdmin::isOwner($me);
    }

    private function fillForm(): void
    {
        $setup = app(Setup::class);
        $this->limits = ['month' => $setup->limit() === 0 ? '' : number_format($setup->limit() / Money::DOLLAR, 2, '.', ''), 'member_day' => (string) $setup->number('member_day'), 'hour' => (string) $setup->number('hour'), 'thread' => (string) $setup->thread()];
        $this->company = $setup->company();
        $this->name = $setup->name();
        $this->voice = trim((string) ($setup->get('voice') ?? Prompts::VOICE));
        $this->resetErrorBag();
    }

    /** What went wrong with a key or a call, for the owner. */
    public static function trouble(?string $why): string
    {
        return match ($why) {
            Trouble::KEY => 'Key refused', Trouble::CREDIT => 'No credit left, or a limit there is reached', Trouble::UNREADABLE => 'The saved key can’t be read here',
            Trouble::BUSY => 'Too busy', Trouble::DOWN => 'Couldn’t be reached', Trouble::LOST => 'No answer in time', Trouble::REFUSED => 'Request not accepted', 'limit' => 'The monthly limit is reached', default => 'It didn’t work',
        };
    }

    private function said(string $what = 'Saved.'): void
    {
        Notification::make()->title($what)->success()->send();
    }

    /** @param array<string, mixed> $details never the key */
    private function log(string $what, array $details = []): void
    {
        $me = auth()->user();
        app(AuditLog::class)->record($me instanceof User ? $me : null, $what, details: $details);
    }
}
