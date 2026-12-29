<?php

namespace Forumwright\Admin\Pages;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\Approvals;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Hero;
use Forumwright\Door\Door;
use Forumwright\Door\Opening;
use Forumwright\Door\Openings;
use Forumwright\Joining\Questions;
use Forumwright\Mail\WeAreOpen;
use Forumwright\Models\Course;
use Forumwright\Models\Page as BuiltPage;
use Forumwright\Models\User;
use Forumwright\Networks\Networks;
use Forumwright\Pages\Pages;
use Forumwright\Pages\Renderer;
use Forumwright\Passkeys\Passkeys;
use Forumwright\Passkeys\Site;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/** Who gets in: closing the whole community to visitors, for good or until the owner opens it. Theirs alone. */
final class WhoGetsIn extends Page
{
    protected string $view = 'forumwright::admin.who-gets-in';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static ?string $navigationLabel = 'Who gets in';

    protected static ?string $title = 'Who gets in';

    protected static ?string $slug = 'who-gets-in';

    protected static ?int $navigationSort = 89;

    /** The switch. Nothing changes until close() or open(). */
    public bool $shut = false; // never "on": Livewire has that name itself

    public string $kind = Door::MEMBERS;

    /** The owner says yes to each new member. */
    public bool $ask = true;

    public string $front = 'door';

    public string $line = '';

    /** What becomes of the copies on other networks: nothing is picked beforehand. */
    public ?string $elsewhere = null;

    public string $find = '';

    /** The opening day's page, instead of the switch. */
    #[Url]
    public bool $opening = false;

    /** For whom it opens: Door::OPEN or Door::MEMBERS. */
    public string $whom = Door::OPEN;

    public bool $mail = true;

    /** Both emails are shown before anything is sent. */
    public bool $reading = false;

    /** @return list<string> */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [self::getRouteName(), JoiningQuestions::getRouteName()];
    }

    public static function canAccess(): bool
    {
        return BackupsAdmin::canAccess();
    }

    public function mount(Door $door, Approvals $approvals): void
    {
        $this->shut = $door->closed();
        $this->kind = $door->waiting() ? Door::WAITING : Door::MEMBERS;
        $this->ask = ! $door->closed() || $approvals->requiredForNewMembers();
        $this->front = $door->showsHome() && $this->hasHome() ? 'home' : 'door';
        $this->line = $door->line();
        $this->opening = $this->opening && $door->waiting();
        $this->mail = app(Opening::class)->toldBefore() === null;
    }

    /** While it's closed already, these three count at once. Another kind, or opening it, asks first. */
    public function updated(string $name): void
    {
        abort_unless(self::canAccess(), 403);
        $this->tidy();
        $door = app(Door::class);
        if (! in_array($name, ['ask', 'front', 'line'], true) || ! $this->shut || $door->state() !== $this->kind) {
            return;
        }
        if ($name === 'ask') {
            $this->approve($this->ask);
        } else {
            $door->set($this->kind, ['line' => $this->line, 'front' => $this->front]);
        }
        Notification::make()->title('Saved.')->success()->send();
    }

    public function close(): void
    {
        abort_unless(self::canAccess(), 403);
        $this->tidy();
        $this->resetErrorBag();
        $copies = app(Networks::class)->copies()['n'];
        if ($this->kind === Door::MEMBERS && $copies > 0 && ! in_array($this->elsewhere, [Door::STAY, Door::DELETE], true)) {
            $this->addError('elsewhere', 'Pick one of the two, then you can close it.');

            return;
        }
        $door = app(Door::class);
        if (! $door->closed()) {
            app(Settings::class)->forget(Door::APPROVAL_BEFORE);
        }
        if ($this->kind === Door::MEMBERS) {
            $this->approve($this->ask);
        }
        $door->set($this->kind, ['line' => $this->line, 'front' => $this->front] + ($this->kind === Door::MEMBERS && $copies > 0 ? ['elsewhere' => (string) $this->elsewhere] : []));
        app(AuditLog::class)->record($this->me(), match (true) {
            $this->kind === Door::WAITING => 'door.waiting', $copies > 0 && $this->elsewhere === Door::DELETE => 'door.members_delete', default => 'door.members',
        });
        $this->shut = true;
        $this->dispatch('door-done');
        Notification::make()->title('It’s closed.')->success()->send();
    }

    public function open(): void
    {
        abort_unless(self::canAccess(), 403);
        app(Door::class)->set(Door::OPEN);
        app(AuditLog::class)->record($this->me(), 'door.open');
        $this->shut = false;
        $this->ask = true;
        $this->elsewhere = null;
        $this->dispatch('door-done');
        Notification::make()->title('It’s open to everybody.')->success()->send();
    }

    /** The opening day. */
    public function openIt(): void
    {
        abort_unless(self::canAccess(), 403);
        $door = app(Door::class);
        $me = $this->me();
        if (! $door->waiting() || $me === null) {
            $this->opening = false; // opened in another window meanwhile

            return;
        }
        $this->whom = $this->whom === Door::MEMBERS ? Door::MEMBERS : Door::OPEN;
        if ($this->whom === Door::MEMBERS) {
            $this->approve(true);
            $door->set(Door::MEMBERS, ['line' => '']);
            app(AuditLog::class)->record($me, 'door.open_members');
            $this->kind = Door::MEMBERS;
            $this->ask = true;
        } else {
            $this->open();
        }
        app(Opening::class)->begin($me, $this->whom, $this->mail);
        $this->opening = false;
        $this->reading = false;
    }

    /** They opened without telling anybody, and do now. */
    public function tellThem(): void
    {
        abort_unless(self::canAccess(), 403);
        $last = app(Opening::class)->last();
        $me = $this->me();
        if ($last !== null && ! $last['mail'] && $me !== null && ! app(Door::class)->waiting()) {
            app(Opening::class)->tellNow();
            Notification::make()->title('The emails are on their way.')->success()->send();
        }
    }

    /** "I'd rather leave them": while the ten minutes run. */
    public function leaveThem(): void
    {
        abort_unless(self::canAccess(), 403);
        $door = app(Door::class);
        if ($door->state() === Door::MEMBERS && ! $door->takesBack()) {
            $door->set(Door::MEMBERS, ['elsewhere' => Door::STAY]);
            app(AuditLog::class)->record($this->me(), 'door.leave_copies');
            Notification::make()->title('They stay where they are.')->success()->send();
        }
    }

    public function letIn(int $id): void
    {
        $this->early($id, now());
        $this->find = '';
    }

    public function takeOff(int $id): void
    {
        $this->early($id, null);
    }

    private function early(int $id, ?\DateTimeInterface $since): void
    {
        abort_unless(self::canAccess(), 403);
        $user = $this->people()->findOrFail($id);
        $user->forceFill(['early_in_at' => $since])->saveQuietly();
        app(AuditLog::class)->record($this->me(), $since === null ? 'door.early_off' : 'door.early', 'user', $user->id);
    }

    /** Only whether anybody can make a new passkey. Those there are work on: a click here must never lock a member out. */
    public function offerPasskeys(bool $yes): void
    {
        abort_unless(self::canAccess(), 403);
        if ($yes === Site::offered() || Site::id() === null) {
            return;
        }
        app(Settings::class)->set(Site::OFFERED, $yes);
        app(AuditLog::class)->record($this->me(), $yes ? 'passkeys.on' : 'passkeys.off');
        Notification::make()->title($yes ? 'Members can add passkeys now.' : 'Nobody can make a new passkey anymore.')->success()->send();
    }

    /** One page or course strangers may see while it's closed. */
    public function tick(string $what, int $id, bool $open): void
    {
        abort_unless(self::canAccess(), 403);
        $one = ($what === 'page' ? $this->pages() : $this->courses())->findOrFail($id);
        $one->forceFill(['open_when_closed' => $open])->saveQuietly();
        app(Renderer::class)->forget();
        app(AuditLog::class)->record($this->me(), $open ? 'door.show' : 'door.hide', $what === 'page' ? 'page' : 'course', $id, ['title' => (string) $one->title]);
    }

    /** While it's closed the owner decides about new members here. What it was before comes back when it opens, unless somebody changed it elsewhere. */
    private function approve(bool $each): void
    {
        $settings = app(Settings::class);
        $before = $settings->get(Door::APPROVAL_BEFORE);
        $now = $each ? 'all' : 'none';
        $settings->set(Door::APPROVAL_BEFORE, ['was' => is_array($before) ? $before['was'] ?? 'none' : (string) $settings->get('registration.approval', 'none'), 'set' => $now]);
        $settings->set('registration.approval', $now);
    }

    private function me(): ?User
    {
        $me = auth()->user();

        return $me instanceof User ? $me : null;
    }

    private function tidy(): void
    {
        $this->kind = $this->kind === Door::WAITING ? Door::WAITING : Door::MEMBERS;
        $this->front = $this->front === 'home' && $this->hasHome() ? 'home' : 'door';
        $this->line = Str::limit(trim(strip_tags($this->line)), 80, '');
    }

    /** A home page of their own, live and for everybody. */
    private function hasHome(): bool
    {
        $id = app(Pages::class)->index()['home'];

        return $id !== null && app(Pages::class)->open()->whereKey($id)->exists();
    }

    /** @return Builder<User> */
    private function people(): Builder
    {
        return User::query()->active()->people()->fromHere();
    }

    /** @return Builder<BuiltPage> */
    private function pages(): Builder
    {
        return app(Pages::class)->open()->where('kind', 'page');
    }

    /** @return Builder<Course> */
    private function courses(): Builder
    {
        return Course::query()->where('status', Course::PUBLISHED);
    }

    /** @return Collection<int, User> */
    private function found(): Collection
    {
        $q = trim(ltrim(trim($this->find), '@'));
        if (mb_strlen($q) < 2) {
            return new Collection;
        }
        $like = addcslashes($q, '%_\\').'%'; // from the start: an index answers it

        return $this->people()->whereNull('early_in_at')->where(fn (Builder $w) => $w->whereLike('handle', $like)->orWhereLike('display_name', $like))
            ->orderBy('handle')->limit(6)->get(['id', 'handle', 'display_name', 'avatar_path']);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $door = app(Door::class);
        $members = Hero::count('people', $this->people()) ?? 0;
        $early = $this->people()->whereNotNull('early_in_at')->orderBy('early_in_at')->limit(200)->get(['id', 'handle', 'display_name', 'avatar_path']);
        $copies = app(Networks::class)->copies();
        $columns = ['id', 'title', 'slug', 'open_when_closed'];
        $settings = app(Settings::class);

        return [
            'hero' => $this->hero($door, $members, $early->count()),
            'asks' => count(app(Questions::class)->asked()), 'state' => $door->state(), 'closed' => $door->closed(), 'early' => $early, 'found' => $this->found(), 'hasHome' => $this->hasHome(),
            'waits' => max(0, $members - 1 - $early->count()), 'copies' => $copies['n'], 'where' => Arr::join($copies['on'], ', ', ' and '),
            'rests' => Arr::join(array_values(array_diff(array_map(fn (string $n): string => Networks::name($n), app(Networks::class)->asking()), ['Bluesky'])), ', ', ' and '),
            'followers' => DB::table('fed_followers')->count(), 'signUps' => (bool) $settings->get('registration.open', config('forumwright.registration_open')),
            'built' => $this->pages()->orderBy('title')->limit(100)->get($columns), 'sold' => $this->courses()->orderBy('title')->limit(100)->get($columns),
            'fromExtensions' => app(Openings::class)->ofExtensions($this->kind === Door::WAITING),
            'passkeys' => $this->opening ? null : $this->passkeys(),
            'minutes' => $door->minutesLeft(), 'opened' => $this->opening ? null : $this->opened($door->state()), 'told' => $this->opening ? $this->told() : null, 'letters' => $this->opening && $this->reading ? $this->letters() : [],
            'preview' => route('forumwright.door.preview', ['kind' => $this->shut ? $this->kind : Door::OPEN, 'front' => $this->front, 'line' => $this->line, 'ask' => $this->ask ? 1 : 0]),
            'address' => preg_replace('~^https?://~', '', rtrim((string) config('app.url'), '/')),
        ];
    }

    /** @return array{on: bool, can: bool, note: string, about: string} */
    private function passkeys(): array
    {
        $keys = app(Passkeys::class);
        $n = $keys->owners();
        $id = Site::id();
        $on = Site::offered();
        $only = Site::stopped() ? $keys->onlyHere() : 0;

        return ['on' => $on, 'can' => $id !== null,
            'note' => match (true) {
                Site::stopped() => 'Stopped on the server: FW_PASSKEYS=off is in your .env file. Until that line is gone, nobody can sign in with a passkey.'
                    .($only === 0 ? '' : ($only === 1 ? ' One member has' : ' '.number_format($only).' members have').' passkeys and no authenticator app: that takes the password and a recovery code now.'),
                $id === null => 'Browsers allow passkeys only on an address with https and a name, such as https://forum.example.com. Yours isn’t one.',
                default => '',
            },
            'about' => $id === null ? '' : match (true) {
                $n === 0 => 'Nobody has one yet. If you switch this off later, nobody can make a new one, and whoever has one still signs in with it.',
                $n === 1 => $on ? 'One member has one. If you switch this off, nobody can make a new one. That member still signs in with theirs and can remove it.' : 'Nobody can make a new one. The one member who has one still signs in with it and can remove it.',
                $on => number_format($n).' members have one. If you switch this off, nobody can make a new one. They still sign in with theirs and can remove them.',
                default => 'Nobody can make a new one. The '.number_format($n).' members who have one still sign in with theirs and can remove them.',
            }];
    }

    /** @return array{new: int, others: int, none: int, before: int|null, names: \Illuminate\Support\Collection<int, string>} */
    private function told(): array
    {
        $o = app(Opening::class);
        $by = (int) auth()->id();

        return ['new' => $o->newcomers()->count(), 'others' => $o->others($by)->count(), 'none' => $o->unreachable()->count(), 'before' => $o->toldBefore(), 'names' => $o->unreachable()->orderBy('display_name')->limit(30)->pluck('display_name')];
    }

    /** @return array<string, string> both emails as they go out, with a link that leads nowhere */
    private function letters(): array
    {
        $me = $this->me() ?? new User;
        $o = app(Opening::class);

        return ['To those who set a password first' => (string) (new WeAreOpen($o->newcomers()->first() ?? $me, route('password.request')))->render(), 'To everybody else' => (string) (new WeAreOpen($o->others((int) $me->id)->first() ?? $me))->render()];
    }

    /** @return array{when: string, for: string, mail: bool, sent: int, bad: int, waits: array{next: int, us: bool}|null, left: int, came: int, all: int, last: Collection<int, User>}|null */
    private function opened(string $state): ?array
    {
        $o = app(Opening::class);
        $last = $o->last();
        if ($last === null || $last['for'] !== $state || ($state === Door::MEMBERS && app(Door::class)->since() > $last['at'])) {
            return null; // closed again since, or opened further. Or both: then it's only for members, as on that day, and still not news
        }
        $at = now()->setTimestamp($last['at']);

        return ['when' => $at->gt(now()->subMinute()) ? 'Since a moment ago' : 'Opened '.$at->diffForHumans(), 'for' => $last['for'], 'mail' => $last['mail'], 'sent' => DB::table('opening_emails')->whereNotNull('sent_at')->count(), 'bad' => DB::table('opening_emails')->whereNull('sent_at')->count(), 'waits' => $last['mail'] ? $o->waits() : null, 'left' => $last['mail'] ? $o->waiting()->count() : 0,
            'came' => $o->arrived($last['at']), 'all' => $o->members()->count(),
            'last' => $o->members()->where('last_seen_at', '>=', $at)->orderByDesc('last_seen_at')->limit(5)->get(['id', 'handle', 'display_name', 'avatar_path', 'last_seen_at'])];
    }

    private function hero(Door $door, int $members, int $early): Hero
    {
        $all = Hero::short($members);
        if (! $door->closed()) {
            $joins = app(Approvals::class);

            return new Hero('people', 'globe-alt', 'Everybody can look around', 'Visitors and search engines see everything your groups and tags allow.', ['ok', 'Open'], [
                ['v' => $all, 't' => $members === 1 ? 'member' : 'members'], ['icon' => 'eye', 'c' => 'ok', 't' => 'visitors look in'],
                $joins->signUpsOpen() ? ['icon' => 'users', 'c' => 'ok', 't' => $joins->requiredForNewMembers() ? 'join with your yes' : 'anyone can join'] : ['icon' => 'lock-closed', 'c' => 'off', 't' => 'nobody new can join'],
            ]);
        }
        if (! $door->waiting()) {
            $joins = app(Approvals::class);

            return new Hero('good', 'lock-closed', 'Closed to visitors', 'Your members notice nothing. Everybody else meets the door.', ['ok', 'Only for members'], [
                ['v' => $all, 't' => $members === 1 ? 'member' : 'members'], ['icon' => 'lock-closed', 'c' => 'ok', 't' => 'visitors meet the door'],
                match (true) {
                    ! $joins->signUpsOpen() => ['icon' => 'x-mark', 'c' => 'off', 't' => 'nobody new can join'],
                    $joins->requiredForNewMembers() => ['icon' => 'check', 'c' => 'ok', 't' => 'you say yes'],
                    default => ['icon' => 'exclamation-triangle', 'c' => 'wait', 't' => 'anyone can join'],
                },
            ]);
        }
        $wait = max(0, $members - 1 - $early);

        return new Hero('needs', 'lock-closed', 'Nobody gets in until you open', ($early === 0 ? 'Only you can look around and get it ready. ' : 'You and '.$early.($early === 1 ? ' person' : ' people').' can look around and get it ready. ')
            .($wait === 0 ? '' : number_format($wait).($wait === 1 ? ' member waits.' : ' members wait.')), ['wait', 'Not open yet'], [
                ['v' => Hero::short($early + 1), 'c' => 'ok', 't' => 'can come in already', 'p' => (int) round(($early + 1) / max(1, $members) * 100)],
                ['v' => Hero::short($wait), 'c' => 'wait', 't' => 'wait for the opening', 'p' => (int) round($wait / max(1, $members) * 100)],
            ]);
    }
}
