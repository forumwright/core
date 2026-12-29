<?php

namespace Forumwright\Admin\Pages;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Hero;
use Forumwright\Door\Door;
use Forumwright\Forum\TagPermissions;
use Forumwright\Import\ForumImporter;
use Forumwright\Import\ImportedAreas;
use Forumwright\Import\ImportInvites;
use Forumwright\Import\ImportSource;
use Forumwright\Import\RunImport;
use Forumwright\Import\SendImportInvites;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Import: bring a community over: a Flarum, phpBB, XenForo or Discourse database (only read, never changed), Circle
 * through its API, or Skool's members export. Check what's there, start it, and watch it run in the background.
 * Running it again brings only what's new, so a community can move in two steps. Then invite the members over.
 *
 * @property-read Schema $form
 */
final class Import extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected string $view = 'forumwright::admin.import';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static ?string $navigationLabel = 'Import';

    protected static ?string $title = 'Import a community';

    protected static ?string $slug = 'import';

    protected static ?int $navigationSort = 95;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, int>|null */
    public ?array $survey = null;

    /** @var list<string>|null the areas that will come over for admins only */
    public ?array $closing = null;

    /** @var array{count: int, from: list<string>}|null discussions this run takes out of tags that are open here */
    public ?array $moving = null;

    public bool $wasPrivate = false;

    /** The owner's: it can bring in admins, and it holds the old community's password. */
    public static function canAccess(): bool
    {
        return BackupsAdmin::canAccess();
    }

    public function mount(ImportSource $source): void
    {
        $this->form->fill($source->details() + ['password' => '']);
    }

    public function form(Schema $schema): Schema
    {
        $saved = app(ImportSource::class)->details()['has_password'];

        return $schema->components([
            Section::make('Where it’s coming from')->description('Only read, never changed. It can stay open while the import runs.')->schema([
                ToggleButtons::make('source')->label('From')->options(collect(ImportSource::SOURCES)->map(fn ($s) => $s['name'])->all())->inline()->required()->live()
                    ->afterStateUpdated(function ($state, $set) {
                        $s = ImportSource::SOURCES[$state] ?? null;
                        if ($s) {
                            $set('driver', $s['driver']);
                            $set('prefix', $s['prefix']);
                            $set('port', $s['driver'] === 'pgsql' ? 5432 : 3306);
                        }
                    }),
                TextInput::make('token')->label('Circle API token')->password()->autocomplete('off')
                    ->placeholder($saved ? 'Saved. Paste a new one to replace it.' : '')
                    ->helperText('In Circle: Settings → Developers → API tokens → Admin V2. The Admin API needs Circle’s Business plan or higher; a big community can use a good part of the month’s 5,000 requests.')
                    ->visible(fn ($get) => $get('source') === 'circle'),
                FileUpload::make('csv')->label('Skool members export (CSV)')->disk('local')->directory('imports/upload')->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])->maxSize(20480)
                    ->helperText('In Skool: Members → Export. It has names, emails and join dates. Skool has no way to export posts or the Classroom: rebuild a course from an outline sheet in the course builder.')
                    ->visible(fn ($get) => $get('source') === 'skool'),
                Grid::make(2)->visible(fn ($get) => ! in_array($get('source'), ['circle', 'skool'], true))->schema([
                    Select::make('driver')->label('Database')->options(ImportSource::DRIVERS)->required(),
                    TextInput::make('host')->label('Host')->required(),
                    TextInput::make('port')->label('Port')->numeric()->required(),
                    TextInput::make('database')->label('Database name')->required(),
                    TextInput::make('username')->label('User')->required(),
                    TextInput::make('password')->label('Password')->password()->autocomplete('off')->placeholder($saved ? 'Saved. Type a new one to replace it.' : ''),
                    TextInput::make('prefix')->label('Table prefix')->placeholder('none')->helperText('From the forum’s config file: phpBB usually phpbb_, XenForo xf_, Flarum and Discourse often none.'),
                    TextInput::make('avatars_from')->label('The old forum’s address')->url()->placeholder('https://forum.example.com')->helperText('To copy avatars. Empty: members keep their initials.'),
                ]),
                Toggle::make('keep_staff')->label('The old forum’s admins and moderators keep their roles here')->visible(fn ($get) => $get('source') !== 'skool'),
            ]),
        ])->statePath('data');
    }

    public function check(ImportSource $source): void
    {
        $state = $this->form->getState();
        if (($state['source'] ?? '') === 'circle' && ($state['token'] ?? '') !== '') {
            $state['password'] = $state['token'];
        }
        if (($state['source'] ?? '') === 'skool' && is_string($state['csv'] ?? null) && $state['csv'] !== '') {
            Storage::disk('local')->move($state['csv'], ImportSource::SKOOL_CSV.'.new');
            Storage::disk('local')->delete(ImportSource::SKOOL_CSV);
            Storage::disk('local')->move(ImportSource::SKOOL_CSV.'.new', ImportSource::SKOOL_CSV);
        }
        $source->save($state + ['owner_id' => auth()->id()]);
        $this->data['token'] = '';
        $this->data['csv'] = null;
        $this->data['password'] = '';
        $this->look($source);
    }

    /** Read the old community: how much there is, and which areas come over for admins only. Nothing starts before that was shown. */
    public function look(ImportSource $source): void
    {
        try {
            $importer = $source->importer();
            [$this->survey, $this->closing, $this->moving, $this->wasPrivate] = [$importer->survey(), $importer->closedAreas(), $importer->moving(), $importer->privateAsAWhole()];
            Notification::make()->title('Connected. Here’s what will come over.')->success()->send();
        } catch (Throwable $e) {
            $this->survey = $this->closing = $this->moving = null;
            Notification::make()->title('Couldn’t read it: '.mb_substr($e->getMessage(), 0, 200))->danger()->send();
        }
    }

    public function start(ImportSource $source): void
    {
        if ($this->survey === null) {
            $this->look($source);

            return;
        }
        ForumImporter::restart($source->details()['source']);
        RunImport::begin();
        Notification::make()->title('Import started. It runs in the background: you can leave this page.')->success()->send();
    }

    /** Go on with one that stopped halfway, from where it was. */
    public function carryOn(): void
    {
        if (RunImport::stalled()) {
            RunImport::begin();
            Notification::make()->title('It goes on where it stopped. This can take a minute to show.')->success()->send();
        }
    }

    /** The owner looked at the tags an older version imported. */
    public function checked(): void
    {
        ImportedAreas::check($this->me());
        Notification::make()->title('Good. These tags stay as they are.')->success()->send();
    }

    /** A tag for a private area opens to moderators as well: to read, start and reply. */
    public function letModeratorsIn(int $tag, TagPermissions $permissions): void
    {
        $tag = $this->areas()->firstWhere('id', $tag);
        if ($tag !== null && ($permissions->seenBy()[$tag->id] ?? '') === TagPermissions::ADMINS) {
            $permissions->write($this->me(), $tag, array_fill_keys(array_keys(TagPermissions::CHOICES), TagPermissions::STAFF));
            Notification::make()->title('Moderators can read and post in “'.$tag->name.'” now.')->success()->send();
        }
    }

    /** Email everyone this import brought in who hasn't signed in yet: a link to set their password here. */
    public function invite(ImportSource $source): void
    {
        $ran = (string) (ForumImporter::status()['source'] ?? '') ?: $source->details()['source'];
        if (app(Door::class)->waiting()) {
            Notification::make()->title('Your community isn’t open yet, so nobody is invited now. You decide who gets an email when you open it.')->warning()->send();

            return;
        }
        $n = ImportInvites::waiting($ran)->count();
        SendImportInvites::dispatch($ran);
        Notification::make()->title($n === 1 ? 'Inviting 1 member: the email goes out in the background.' : 'Inviting '.number_format($n).' members: the emails go out in the background.')->success()->send();
    }

    public function forget(ImportSource $source): void
    {
        $source->forget();
        $this->form->fill($source->details() + ['password' => '']);
        $this->survey = $this->closing = $this->moving = null;
        Notification::make()->title('Connection details removed.')->success()->send();
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User && self::canAccess(), 403);

        return $me;
    }

    /** The source the last run read, not whatever is picked in the form since. */
    private function ran(): string
    {
        $ran = (string) (ForumImporter::status()['source'] ?? '');

        return array_key_exists($ran, ImportSource::SOURCES) ? $ran : app(ImportSource::class)->details()['source'];
    }

    /** @return Collection<int, Tag> the tags for the private areas of what was imported last */
    private function areas(): Collection
    {
        return app(ImportedAreas::class, ['source' => $this->ran()])->closed();
    }

    /**
     * Who looked after a part of the old community, with the member they are here.
     *
     * @param  list<array{user: int, admin: bool, areas: list<string>}>  $list
     * @return Collection<int, array{user: User, admin: bool, areas: list<string>, roles: string}>
     */
    private function partStaff(array $list): Collection
    {
        $users = User::query()->with('assignedRoles')->whereKey(array_column($list, 'user'))->whereNull('anonymized_at')->get()->keyBy('id');

        return collect($list)->filter(fn (array $p) => $users->has($p['user']))
            ->map(fn (array $p) => ['user' => $users[$p['user']], 'roles' => $users[$p['user']]->assignedRoles->pluck('name')->implode(', ')] + $p)->values();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $status = ForumImporter::status();
        $details = app(ImportSource::class)->details();
        $ran = $this->ran(); // a Skool run's numbers never sit under Circle's stage names
        $stages = (ImportSource::SOURCES[$ran]['class'])::STAGES;
        $at = array_search($status['stage'] ?? $stages[0], $stages, true);
        $done = ($status['stage'] ?? '') === 'done';
        $running = ! $done && isset($status['started_at']) && ! isset($status['error']);
        $stalled = $running && RunImport::stalled();
        $percent = $done ? 100 : (int) round((($at === false ? 0 : $at) / count($stages)) * 100);
        $configured = $details['database'] !== '' || $details['has_password'] || $details['has_csv'];
        $picked = (string) ($this->data['source'] ?? $details['source']);

        return ['status' => $status, 'stages' => $stages, 'running' => $running, 'stalled' => $stalled, 'done' => $done,
            'percent' => $percent, 'configured' => $configured,
            'private' => $done ? $this->areas() : collect(), 'seenBy' => $done ? app(TagPermissions::class)->seenBy() : [], 'partStaff' => $this->partStaff($done ? $status['part_staff'] ?? [] : []),
            'unchecked' => ImportedAreas::unchecked(),
            'ran' => $ran, 'ranName' => ImportSource::SOURCES[$ran]['name'], 'started' => isset($status['started_at']),
            'command' => array_key_exists($picked, ImportSource::SOURCES) ? $picked : 'flarum',
            'hero' => $this->hero($configured, $running, $done, $stalled || ! empty($status['error']), $percent, ImportSource::SOURCES[$ran]['name']),
            'invitable' => $done ? ImportInvites::waiting($ran)->count() : 0];
    }

    private function hero(bool $configured, bool $running, bool $done, bool $stopped, int $percent, string $from): Hero
    {
        $steps = fn (int $at) => Hero::steps(['connect it', 'import', 'look it over'], $at);

        return match (true) {
            $done => new Hero('good', 'arrow-down-tray', 'Your community is here', 'Look it over. Run the import again to bring the last posts from '.$from.'.', ['ok', 'Imported'], $steps(3), true),
            $stopped => new Hero('needs', 'arrow-down-tray', 'The import stopped', 'What came over so far is kept. The reason is below; start it again to go on.', ['wait', 'Needs you'], $steps(2), true),
            $running => new Hero('site', 'arrow-down-tray', 'Bringing your community over', 'It runs in the background. You can close this page.', ['wait', $percent.'% done'], $steps(2), true),
            $configured => new Hero('site', 'arrow-down-tray', 'Ready to import from '.$from, 'Your old community is only read, never changed.', null, $steps(2), true),
            default => new Hero('site', 'arrow-down-tray', 'Bring your community with you', 'From Flarum, phpBB, XenForo and others. The old one is only read.', null, $steps(1), true),
        };
    }
}
