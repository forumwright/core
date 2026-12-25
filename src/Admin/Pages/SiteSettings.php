<?php

namespace Forumwright\Admin\Pages;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Activity\Sidebar;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\App\HomeScreen;
use Forumwright\Http\Controllers\HomeController;
use Forumwright\Members\Zones;
use Forumwright\Models\CourseModule;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Sharing;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;

/**
 * The site's name, tagline, time zone, sign-ups, approval and the first trust level.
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
            'tagline' => (string) $settings->get('site.tagline', ''),
            'time_zone' => app(Zones::class)->site(),
            'home' => HomeController::front($settings),
            'home_members' => (string) $settings->get('site.home_members', 'discussions'),
            'registration_open' => (bool) $settings->get('registration.open', config('forumwright.registration_open')),
            'approval' => (string) $settings->get('registration.approval', 'none'),
            'level1_hours' => (int) $settings->get('trust.level1_hours', 24),
            'app_enabled' => (bool) $settings->get('app.enabled', true),
            'app_background' => (string) $settings->get('app.background', HomeScreen::LIGHT),
            'share_networks' => app(Sharing::class)->networks(),
            'sidebar' => array_values(array_filter(Sidebar::WIDGETS, fn (string $w) => (bool) $settings->get('sidebar.'.$w, true))),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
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
            TextInput::make('tagline')->label('Tagline')->maxLength(160)->helperText('One line under the name on the home page.'),
            Select::make('time_zone')->label('Time zone')->required()->selectablePlaceholder(false)->searchable()->options(self::zones())->live()
                ->helperText(fn (?string $state) => new HtmlString(view('forumwright::admin.time-zone', ['moves' => self::moves($state)])->render())),
            Toggle::make('registration_open')->label('Anyone can create an account'),
            Select::make('approval')->label('New members')->required()->options([
                'none' => 'Can take part right away (the trust levels still limit links and uploads)',
                'all' => 'Wait for a moderator to approve them',
            ]),
            TextInput::make('level1_hours')->label('Hours before a new member reaches trust level 1')->numeric()->minValue(0)->maxValue(720)->required()
                ->helperText('Level 1 lifts the first-day limits (links, uploads, messages). Needs a confirmed email.'),
            Toggle::make('app_enabled')->label('Open as an app from the home screen')->helperText('On phones and computers, members can add the forum to their home screen and open it as its own app, with a splash screen, an offline page and pull to refresh. Off: it opens in the browser.'),
            ColorPicker::make('app_background')->label('App splash screen color')->helperText('Behind the icon while the app opens (phones in dark mode get dark). An opaque color.')->regex(HomeScreen::COLOUR)->required(),
            CheckboxList::make('share_networks')->label('Share menu')->helperText('Where the Share button offers to send a link, besides copying it. On phones it opens the phone’s own share sheet instead. Private posts only ever offer Copy link.')->options(Sharing::NETWORKS)->columns(3),
            CheckboxList::make('sidebar')->label('Sidebar widgets')->helperText('Beside the discussions list and on the home page.')->options([
                'online' => 'Online now: who’s here, and the most ever online',
                'hot' => 'Hot discussions',
                'newest' => 'Newest members',
                'stats' => 'Community stats',
            ])->columns(2),
        ])->statePath('data');
    }

    public function save(Settings $settings): void
    {
        $data = $this->form->getState();
        $settings->set('site.name', (string) $data['name']);
        $settings->set('site.tagline', (string) ($data['tagline'] ?? ''));
        $settings->set('site.home', in_array($data['home'] ?? null, ['feed', 'page'], true) ? $data['home'] : 'discussions');
        if (isset($data['home_members'])) {
            $settings->set('site.home_members', $data['home_members'] === 'page' ? 'page' : 'discussions');
        }
        $settings->set(Zones::SITE, Zones::known((string) $data['time_zone']) ?? 'UTC');
        $settings->set('registration.open', (bool) $data['registration_open']);
        $settings->set('registration.approval', $data['approval'] === 'all' ? 'all' : 'none');
        $settings->set('trust.level1_hours', max(0, min(720, (int) $data['level1_hours'])));
        $settings->set('app.enabled', (bool) ($data['app_enabled'] ?? true));
        foreach (Sidebar::WIDGETS as $w) {
            $settings->set('sidebar.'.$w, in_array($w, (array) ($data['sidebar'] ?? []), true));
        }
        app(Sharing::class)->set((array) ($data['share_networks'] ?? []));
        $settings->set('app.background', preg_match(HomeScreen::COLOUR, (string) ($data['app_background'] ?? '')) ? strtolower((string) $data['app_background']) : HomeScreen::LIGHT);
        Notification::make()->title('Saved.')->success()->send();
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
        $open = (bool) $settings->get('registration.open', config('forumwright.registration_open'));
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
