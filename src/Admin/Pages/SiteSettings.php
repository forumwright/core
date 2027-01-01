<?php

namespace Forumwright\Admin\Pages;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\Approvals;
use Forumwright\Activity\Sidebar;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\App\HomeScreen;
use Forumwright\Door\Door;
use Forumwright\Embeds\Sites;
use Forumwright\Http\Controllers\HomeController;
use Forumwright\Mail\MailSetup;
use Forumwright\Members\Zones;
use Forumwright\Models\CourseModule;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Sharing;
use Forumwright\Settings\Welcome;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;

/**
 * The site's name, the welcome banner's words, time zone, sign-ups, approval and the first trust level.
 *
 * @property-read Schema $form
 */
final class SiteSettings extends Page implements HasSchemas
{
    use ChangesTheSite;
    use InteractsWithSchemas;

    protected string $view = 'forumwright::admin.site-settings';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Site';

    protected static ?string $title = 'Site settings';

    protected static ?string $slug = 'site';

    protected static ?int $navigationSort = 90;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(Settings $settings): void
    {
        $this->form->fill([
            'name' => (string) $settings->get('site.name', config('app.name')),
            'tagline' => app(Welcome::class)->own('line'),
            'welcome_members' => app(Welcome::class)->own('members'),
            'welcome_visitors' => app(Welcome::class)->own('visitors'),
            'time_zone' => app(Zones::class)->site(),
            'home' => HomeController::front($settings),
            'home_members' => (string) $settings->get('site.home_members', 'discussions'),
            'registration_open' => (bool) $settings->get('registration.open', config('forumwright.registration_open')),
            'approval' => (string) $settings->get('registration.approval', 'none'),
            'level1_hours' => (int) $settings->get('trust.level1_hours', 24),
            'app_enabled' => (bool) $settings->get('app.enabled', true),
            'app_background' => (string) $settings->get('app.background', HomeScreen::LIGHT),
            'embeds_on' => (bool) $settings->get('embeds.on', true),
            'embeds_new' => (bool) $settings->get('embeds.new', false),
            'embeds_never' => app(Sites::class)->all(),
            'share_networks' => app(Sharing::class)->networks(),
            'sidebar' => array_values(array_filter(Sidebar::WIDGETS, fn (string $w) => (bool) $settings->get('sidebar.'.$w, true))),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Your community')->schema([
                TextInput::make('name')->label('Site name')->required()->maxLength(80),
                Select::make('home')->label('Front page')->required()->options([
                    'discussions' => 'Discussions: the forum, newest activity first',
                    'feed' => 'Activity feed: group posts and discussions together',
                    ...(app(Pages::class)->index()['home'] === null ? [] : ['page' => 'A page you build: your own home page']),
                ])->live()->helperText(app(Pages::class)->index()['home'] === null ? 'What people see first at your address. To build your own home page, open Pages.' : 'What people see first at your address. The others stay one click away.'),
                Select::make('home_members')->label('Signed-in members see')->required()->options([
                    'discussions' => 'Discussions, right away',
                    'page' => 'The home page, like everyone else',
                ])->visible(fn (Get $get): bool => $get('home') === 'page'),
                Select::make('time_zone')->label('Time zone')->required()->selectablePlaceholder(false)->searchable()->options(self::zones())->live()
                    ->helperText(fn (?string $state) => new HtmlString(view('forumwright::admin.time-zone', ['moves' => self::moves($state)])->render())),
            ]),
            Section::make(__('forumwright::welcome.admin'))->description(__('forumwright::welcome.now'))->schema([
                self::says('welcome_members', 'members')->helperText(__('forumwright::welcome.name')),
                self::says('welcome_visitors', 'visitors')->notRegex(Welcome::NAME)->validationMessages(['not_regex' => __('forumwright::welcome.no_name')]),
                self::says('tagline', 'line')->helperText(__('forumwright::welcome.admin_line_help')),
            ]),
            Section::make('Joining')->schema([
                Toggle::make('registration_open')->label('Anyone can create an account')->disabled(fn (): bool => self::joiningIsTheOwners())
                    ->helperText(fn (): ?string => self::joiningIsTheOwners() ? self::OWNERS : null),
                Select::make('approval')->label('New members')->required()->options([
                    'none' => 'Can take part right away (the trust levels still limit links and uploads)',
                    'all' => 'Wait for a moderator to approve them',
                ])->disabled(fn (): bool => self::joiningIsTheOwners())->helperText(fn (): ?string => self::joiningIsTheOwners() ? self::OWNERS : null),
                TextInput::make('level1_hours')->label('Hours before a new member reaches trust level 1')->numeric()->minValue(0)->maxValue(720)->required()
                    ->helperText('Level 1 lifts the first-day limits (links, uploads, messages). Needs a confirmed email.'),
            ]),
            Section::make('As an app')->schema([
                Toggle::make('app_enabled')->label('Open as an app from the home screen')->helperText('On phones and computers, members can add the forum to their home screen and open it as its own app, with a splash screen, an offline page and pull to refresh. Off: it opens in the browser.'),
                ColorPicker::make('app_background')->label('App splash screen color')->helperText('Behind the icon while the app opens (phones in dark mode get dark). An opaque color.')->regex(HomeScreen::COLOUR)->required(),
            ]),
            Section::make('Links in posts')->description('What a pasted link turns into. Your members can always choose “Just a link”. Also in private messages, except addresses that look meant for one person.')->schema([
                Toggle::make('embeds_on')->label('Show links as cards')->live()->helperText('Title, words and picture. We fetch them and keep our own copy, so your readers’ browsers never ask the other site.'),
                Toggle::make('embeds_new')->label('Cards from new members')->visible(fn (Get $get): bool => (bool) $get('embeds_on'))->helperText('Off: for people at trust level 0, links to other sites stay plain links. That includes people who write from other networks.'),
                TagsInput::make('embeds_never')->label('Never show cards from')->placeholder('Add a site, like example.com')->visible(fn (Get $get): bool => (bool) $get('embeds_on'))
                    ->helperText('Their links stay links. A moderator can add a site right from a post.')
                    ->nestedRecursiveRules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_string($value) || Sites::named($value) === null) {
                            $fail('That isn’t the address of a site. Type it like example.com.');
                        }
                    }]),
            ]),
            Section::make('Around the site')->schema([
                CheckboxList::make('share_networks')->label('Share menu')->helperText('Where the Share button offers to send a link, besides copying it. On phones it opens the phone’s own share sheet instead. Private posts only ever offer Copy link.')->options(Sharing::NETWORKS)->columns(3),
                CheckboxList::make('sidebar')->label('Sidebar widgets')->helperText('Beside the discussions list and on the home page.')->options([
                    'online' => 'Online now: who’s here, and the most ever online',
                    'hot' => 'Hot discussions',
                    'newest' => 'Newest members',
                    'stats' => 'Community stats',
                ])->columns(2),
            ]),
        ])->statePath('data');
    }

    /** One of the banner's words: empty, it shows ours in gray, and those are what people read. */
    private static function says(string $name, string $field): TextInput
    {
        return TextInput::make($name)->label(__('forumwright::welcome.admin_'.$field))->maxLength(Welcome::LONGEST[$field])->live(onBlur: true)
            ->placeholder(app(Welcome::class)->ours($field))
            ->hintAction(Action::make($name.'_ours')->label(__('forumwright::welcome.ours'))
                ->visible(fn (Get $get): bool => trim((string) $get($name)) !== '')->action(fn (Set $set) => $set($name, '')));
    }

    private const OWNERS = 'While the community is closed, only the owner changes this.';

    /** While the community is closed, who joins and who has to wait is the owner's to say (Who gets in), here too. */
    private static function joiningIsTheOwners(): bool
    {
        $me = auth()->user();

        return app(Door::class)->closed() && ! ($me instanceof User && BackupsAdmin::isOwner($me));
    }

    public function save(Settings $settings): void
    {
        $data = $this->form->getState();
        app(MailSetup::class)->beforeRename();
        $settings->set('site.name', (string) $data['name']);
        app(Welcome::class)->save(['members' => $data['welcome_members'] ?? '', 'visitors' => $data['welcome_visitors'] ?? '', 'line' => $data['tagline'] ?? '']);
        $settings->set('site.home', in_array($data['home'] ?? null, ['feed', 'page'], true) ? $data['home'] : 'discussions');
        if (isset($data['home_members'])) {
            $settings->set('site.home_members', $data['home_members'] === 'page' ? 'page' : 'discussions');
        }
        $settings->set(Zones::SITE, Zones::known((string) $data['time_zone']) ?? 'UTC');
        if (! self::joiningIsTheOwners()) {
            $joining = [$settings->get('registration.open', config('forumwright.registration_open')), $settings->get('registration.approval', 'none')];
            $settings->set('registration.open', (bool) $data['registration_open']);
            $settings->set('registration.approval', $data['approval'] === 'all' ? 'all' : 'none');
            if ([(bool) $joining[0], $joining[1]] !== [(bool) $data['registration_open'], $settings->get('registration.approval')]) {
                $this->wrote('site.joining');
            }
        }
        $settings->set('trust.level1_hours', max(0, min(720, (int) $data['level1_hours'])));
        $settings->set('app.enabled', (bool) ($data['app_enabled'] ?? true));
        foreach (Sidebar::WIDGETS as $w) {
            $settings->set('sidebar.'.$w, in_array($w, (array) ($data['sidebar'] ?? []), true));
        }
        $settings->set('embeds.on', (bool) ($data['embeds_on'] ?? true));
        if (isset($data['embeds_new'])) {
            $settings->set('embeds.new', (bool) $data['embeds_new']);
        }
        $me = auth()->user();
        if (isset($data['embeds_never']) && $me instanceof User) {
            app(Sites::class)->set($me, (array) $data['embeds_never']);
        }
        app(Sharing::class)->set((array) ($data['share_networks'] ?? []));
        $settings->set('app.background', preg_match(HomeScreen::COLOUR, (string) ($data['app_background'] ?? '')) ? strtolower((string) $data['app_background']) : HomeScreen::LIGHT);
        $this->wrote('site.settings');
        Notification::make()->title('Saved.')->success()->send();
        $this->dispatch('fw-share-picture');
    }

    /** What this browser says, from the button under the field. */
    public function useZone(string $zone): void
    {
        if (($known = Zones::fromBrowser($zone)) !== null) {
            $this->data['time_zone'] = $known;
        }
    }

    /** What another zone does to courses that open on a coming day, or null. */
    private static function moves(?string $to): ?string
    {
        $from = app(Zones::class)->site();
        if (Zones::known($to) === null || $to === $from) {
            return null;
        }
        $coming = CourseModule::query()->where('unlock', CourseModule::DATE)->where('unlock_at', '>', now()->subDays(2))
            ->withCount(['lessons' => fn ($q) => $q->where('status', 'published')])->get()
            ->filter(fn (CourseModule $m) => max($m->opensAt($from), $m->opensAt($to)) > now());
        $n = (int) $coming->sum('lessons_count');

        return $n === 0 ? null : number_format($n).($n === 1 ? ' lesson' : ' lessons').' will open at midnight in '.Zones::city($to).' instead of midnight '.($from === 'UTC' ? 'UTC' : 'in '.Zones::city($from)).'.';
    }

    /** @return array<string, string> "New York, United States (9:14 AM)" */
    private static function zones(): array
    {
        $now = now();

        return array_column(array_map(fn (array $z) => [$z['id'], $z['city'].($z['country'] === '' ? '' : ', '.$z['country']).' ('.$now->copy()->utc()->addMinutes($z['away'])->isoFormat('LT').')'], Zones::all()), 1, 0);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['hero' => $this->hero(app(Settings::class))];
    }

    /** The end of "Anyone can join …": what a brand-new member may do and what waits for level 1, by the roles as they are now. */
    private static function atFirst(): string
    {
        $may = function (string $permission, int $level): bool {
            $someone = (new User)->forceFill(['id' => 0, 'trust_level' => $level])->setRelation('assignedRoles', new Collection);

            return app(AccessResolver::class)->can($someone, $permission);
        };
        $wait = array_keys(array_filter(['links' => 'post.links', 'uploads' => 'upload.create', 'messages' => 'message.send'], fn (string $p) => ! $may($p, 0) && $may($p, 1)));

        return ($may('post.create', 0) ? ' and post right away.' : '.')
            .($wait === [] ? '' : ' '.ucfirst(Arr::join($wait, ', ', ' and ')).' come at trust level 1.');
    }

    private function hero(Settings $settings): Hero
    {
        $open = app(Approvals::class)->signUpsOpen(); // not before the opening day either
        $asks = $settings->get('registration.approval', 'none') === 'all';
        $hours = (int) $settings->get('trust.level1_hours', 24);
        $app = (bool) $settings->get('app.enabled', true);
        $name = (string) $settings->get('site.name', config('app.name'));

        return new Hero('site', 'cog-6-tooth',
            match (true) {
                ! $open => 'Closed to new people', $asks => 'Open, with your approval', default => 'Open to everyone',
            },
            match (true) {
                ! $open => 'Your members can sign in. Nobody new can create an account.',
                $asks => 'Anyone can sign up. A moderator approves each new member.',
                default => "Anyone can join {$name}".self::atFirst(),
            },
            chip: $open ? ['ok', 'Open'] : ['off', 'Closed'],
            rings: [
                ['icon' => $open ? 'user-plus' : 'lock-closed', 'c' => $open ? 'ok' : 'off', 't' => match (true) {
                    ! $open => 'nobody can join', $asks => 'join with approval', default => 'anyone can join',
                }],
                $hours > 0 ? ['v' => $hours.'h', 't' => 'until trust level 1'] : ['icon' => 'check', 'c' => 'ok', 't' => 'no wait for trust level 1'],
                ['icon' => $app ? 'device-phone-mobile' : 'globe-alt', 'c' => $app ? 'ok' : 'off', 't' => $app ? 'opens as an app' : 'opens in the browser'],
            ]);
    }
}
