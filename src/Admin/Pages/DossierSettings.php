<?php

namespace Forumwright\Admin\Pages;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Profiles\Dossiers;
use Forumwright\Profiles\ResumeChoices;
use Forumwright\Profiles\ResumeDesigns;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;

/**
 * Professional profiles (Dossier): on or off, whether members can type their own skills, what they can say
 * they're open to, and the skill catalogue they pick from.
 *
 * @property-read Schema $form
 */
final class DossierSettings extends Page implements HasSchemas
{
    use ChangesTheSite;
    use InteractsWithSchemas;

    protected string $view = 'forumwright::admin.site-settings';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'Professional profiles';

    protected static ?string $title = 'Professional profiles';

    protected static ?string $slug = 'professional-profiles';

    protected static ?int $navigationSort = 91;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, array{fields: \Closure(): list<Component>, fill: \Closure(): array<string, mixed>, save: \Closure(array<string, mixed>): void}> */
    private static array $more = [];

    /**
     * A section of Pro's, under the one about resumes.
     *
     * @param  \Closure(): list<Component>  $fields
     * @param  \Closure(): array<string, mixed>  $fill
     * @param  \Closure(array<string, mixed>): void  $save  gets the whole form; a field that wasn't there isn't in it
     */
    public static function addSection(string $name, \Closure $fields, \Closure $fill, \Closure $save): void
    {
        self::$more[$name] = ['fields' => $fields, 'fill' => $fill, 'save' => $save];
    }

    public function mount(Dossiers $dossiers, ResumeDesigns $designs): void
    {
        $this->form->fill([
            'enabled' => $dossiers->enabled(),
            'custom_skills' => $dossiers->customSkills(),
            'resume_read' => (bool) app(Settings::class)->get('resume.read', true),
            'resume_make' => (bool) app(Settings::class)->get('resume.make', true),
            'resume_paper' => $dossiers->resumePaper(),
            'resume_designs' => [ResumeDesigns::PLAIN, ...array_values(array_diff(array_keys($designs->all()), $designs->off()))],
            'resume_color' => array_key_exists($color = (string) app(Settings::class)->get('resume.color', ''), ResumeDesigns::COLORS) ? $color : 'site',
            'open_to' => array_values($dossiers->openToOptions()),
            'catalogue' => $dossiers->catalogue(),
        ] + array_merge(...array_map(fn (array $m) => $m['fill'](), array_values(self::$more)), ...[[]]));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Toggle::make('enabled')->label('Members have a professional profile')
                    ->helperText('Experience and education, skills, languages, certificates and links, under the bio on every profile. Each member picks who sees each part.'),
                Toggle::make('custom_skills')->label('Members can type their own skills')
                    ->helperText('Off: they can only pick from the catalog below.'),
                TagsInput::make('open_to')->label('Open to')->placeholder('Add a choice')
                    ->helperText('What members can say they’re open to, shown as green chips on their profile.'),
            ]),
            Section::make('Resumes')->description('What members can do with their professional profile and a resume. Who may: Roles and permissions, “Use a resume”.')->schema([
                Toggle::make('resume_read')->label('Members can read in a resume')
                    ->helperText('From a PDF, a Word file or LinkedIn. Their browser reads the file, so it never reaches your server.'),
                Toggle::make('resume_make')->label('Members can make a resume')
                    ->helperText('As a PDF, from what’s on their profile. Phone and address go into the PDF only.'),
                Select::make('resume_paper')->label('Paper to start with')->options(['letter' => 'US Letter', 'a4' => 'A4'])->selectablePlaceholder(false)
                    ->helperText('Each member can pick the other one.'),
                ...$this->designs(),
            ]),
            ...array_merge(...array_map(fn (array $m) => $m['fields'](), array_values(self::$more)), ...[[]]),
            Section::make('Skill catalog')->schema([
                Repeater::make('catalogue')->label('Skill catalog')->hiddenLabel()->addActionLabel('Add a group')->collapsible()
                    ->schema([
                        TextInput::make('category')->label('Group')->required()->maxLength(60),
                        TagsInput::make('skills')->label('Skills')->required()->placeholder('Add a skill'),
                    ]),
            ]),
        ])->statePath('data');
    }

    /**
     * Only where there's more than Plain (Pro).
     *
     * @return list<Component>
     */
    private function designs(): array
    {
        $all = app(ResumeDesigns::class)->all();
        if ($all === []) {
            return [];
        }
        $picture = fn (string $name, string $address): string => '<img src="'.e($address).'" alt="" width="440" height="569" loading="lazy" style="display:block;inline-size:100%;block-size:auto;margin-block-end:.5rem;border-radius:.5rem;box-shadow:0 0 0 1px rgb(120 130 150 / .35), 0 .6rem 1.1rem -.6rem rgb(8 14 40 / .6)">'.e($name);

        return [
            CheckboxList::make('resume_designs')->label('Designs members can pick')->allowHtml()->columns(['default' => 2, 'lg' => 4])
                ->options([ResumeDesigns::PLAIN => $picture('Plain', Vite::asset('resources/images/resume/plain.webp'))] + array_map(fn (array $d) => $picture($d['name'], $d['picture']), $all))
                ->disableOptionWhen(fn (string $value) => $value === ResumeDesigns::PLAIN) // ticked, and it stays that way
                ->mutateStateForValidationUsing(fn (?array $state) => array_diff($state ?? [], [ResumeDesigns::PLAIN]))
                ->helperText('Plain is always there, and free: company websites read it best.'),
            Select::make('resume_color')->label('Color to start with')->selectablePlaceholder(false)
                ->options(['site' => 'Your accent color'] + array_combine(array_keys(ResumeDesigns::COLORS), array_map(ucfirst(...), array_keys(ResumeDesigns::COLORS))))
                ->helperText('Each member can pick another one.'),
        ];
    }

    public function save(Settings $settings): void
    {
        $data = $this->form->getState();
        $clean = function ($list, int $max): array {
            $items = array_map(fn ($s) => mb_substr(trim((string) $s), 0, $max), (array) $list);

            return array_slice(array_values(array_unique(array_filter($items, fn ($s) => $s !== ''))), 0, 60);
        };
        $settings->set('dossier.enabled', (bool) $data['enabled']);
        $settings->set('dossier.custom_skills', (bool) $data['custom_skills']);
        $settings->set('resume.read', (bool) ($data['resume_read'] ?? true));
        $settings->set('resume.make', (bool) ($data['resume_make'] ?? true));
        $settings->set('resume.paper', in_array($data['resume_paper'] ?? null, ResumeChoices::PAPERS, true) ? $data['resume_paper'] : ResumeChoices::PAPERS[0]);
        if (isset($data['resume_designs'])) { // the fields are only there with Pro; without, what was chosen stays
            $settings->set('resume.designs_off', array_values(array_diff(array_keys(app(ResumeDesigns::class)->all()), (array) $data['resume_designs'])));
            $settings->set('resume.color', array_key_exists($color = (string) ($data['resume_color'] ?? ''), ResumeDesigns::COLORS) ? $color : null);
        }
        foreach (self::$more as $m) {
            $m['save']($data);
        }
        $settings->set('dossier.open_to', $clean($data['open_to'] ?? [], 40));
        $settings->set('dossier.catalogue', array_values(array_filter(array_map(fn ($row) => [
            'category' => mb_substr(trim((string) ($row['category'] ?? '')), 0, 60),
            'skills' => $clean($row['skills'] ?? [], 60),
        ], (array) ($data['catalogue'] ?? [])), fn ($row) => $row['category'] !== '' && $row['skills'] !== [])));
        $this->wrote('site.profiles');
        Notification::make()->title('Saved.')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['hero' => $this->hero(app(Dossiers::class))];
    }

    private function hero(Dossiers $dossiers): Hero
    {
        $made = Hero::count('dossiers', DB::table('dossiers'));
        if (! $dossiers->enabled()) {
            return new Hero('people', 'identification', 'Professional profiles are off', 'What members filled in is kept for when you turn them on.',
                chip: ['off', 'Off'], rings: [['v' => Hero::short($made), 'c' => 'off', 't' => $made === 1 ? 'profile kept' : 'profiles kept']]);
        }
        $choices = count($dossiers->openToOptions());
        $own = $dossiers->customSkills();

        return new Hero('people', 'identification', 'Professional profiles are on', 'Experience, skills and links. Each member picks who sees them.',
            chip: ['ok', 'On'], rings: [
                ['v' => Hero::short($made), 't' => $made === 1 ? 'member has one' : 'members have one'] + ($made === 0 ? ['c' => 'off'] : []),
                ['v' => $choices, 't' => $choices === 1 ? 'open-to choice' : 'open-to choices'],
                ['icon' => $own ? 'check' : 'list-bullet', 'c' => $own ? 'ok' : 'off', 't' => $own ? 'own skills allowed' : 'skills from your list'],
            ]);
    }
}
