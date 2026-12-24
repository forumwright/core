<?php

namespace Forumwright\Admin\Pages;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Profiles\Dossiers;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\DB;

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

    public function mount(Dossiers $dossiers): void
    {
        $this->form->fill([
            'enabled' => $dossiers->enabled(),
            'custom_skills' => $dossiers->customSkills(),
            'open_to' => array_values($dossiers->openToOptions()),
            'catalogue' => $dossiers->catalogue(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Toggle::make('enabled')->label('Members have a professional profile')
                ->helperText('Experience and education, skills, languages, certificates and links, under the bio on every profile. Each member picks who sees each part.'),
            Toggle::make('custom_skills')->label('Members can type their own skills')
                ->helperText('Off: they can only pick from the catalog below.'),
            TagsInput::make('open_to')->label('Open to')->placeholder('Add a choice')
                ->helperText('What members can say they’re open to, shown as green chips on their profile.'),
            Repeater::make('catalogue')->label('Skill catalog')->addActionLabel('Add a group')->collapsible()
                ->schema([
                    TextInput::make('category')->label('Group')->required()->maxLength(60),
                    TagsInput::make('skills')->label('Skills')->required()->placeholder('Add a skill'),
                ]),
        ])->statePath('data');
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
        $settings->set('dossier.open_to', $clean($data['open_to'] ?? [], 40));
        $settings->set('dossier.catalogue', array_values(array_filter(array_map(fn ($row) => [
            'category' => mb_substr(trim((string) ($row['category'] ?? '')), 0, 60),
            'skills' => $clean($row['skills'] ?? [], 60),
        ], (array) ($data['catalogue'] ?? [])), fn ($row) => $row['category'] !== '' && $row['skills'] !== [])));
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
