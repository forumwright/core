<?php

namespace YourName\Recipes\Admin;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Forumwright\Admin\HasHero;
use Forumwright\Admin\Hero;
use Forumwright\Settings\Settings;
use Forumwright\View\Icons;

final class RecipesSettings extends Page implements HasSchemas
{
    use HasHero;
    use InteractsWithSchemas;

    protected string $view = 'recipes::admin.settings';

    protected static ?string $title = 'Recipes';

    protected static ?string $slug = 'yourname-recipes';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    /** What stands in the band. It's asked each time the page is drawn, so it says what was just saved. */
    protected function hero(): Hero
    {
        $many = (int) app(Settings::class)->get('yourname-recipes.per_page', 12);

        return new Hero(
            area: 'content',
            icon: Icons::svg('book', 28),
            title: 'Recipes your members share',
            line: 'New ones go live right away.',
            chip: ['ok', 'On'],
            rings: [['v' => $many, 't' => 'on a page', 'c' => 'ok']],
        );
    }

    public function mount(Settings $settings): void
    {
        $this->form->fill([
            'per_page' => $settings->get('yourname-recipes.per_page', 12),
            'photos' => $settings->get('yourname-recipes.photos', true),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('What people see')->schema([
                TextInput::make('per_page')->label('Recipes on a page')->helperText('From 5 to 50.')
                    ->numeric()->minValue(5)->maxValue(50)->required(),
                Toggle::make('photos')->label('Show photos in the list'),
            ]),
        ])->statePath('data');
    }

    public function save(Settings $settings): void
    {
        $data = $this->form->getState();
        $settings->set('yourname-recipes.per_page', (int) $data['per_page']);
        $settings->set('yourname-recipes.photos', (bool) $data['photos']);

        Notification::make()->title('Saved.')->success()->send();
    }
}
