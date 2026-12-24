<?php

namespace Forumwright\Admin\Resources\Connections\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Forumwright\Admin\HasHero;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Resources\Connections\ConnectionsResource;
use Forumwright\Members\Connections;
use Forumwright\Models\ConnectionLabel;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageConnections extends ManageRecords
{
    use HasHero;

    protected static string $resource = ConnectionsResource::class;

    protected static ?string $title = 'Connections';

    /** What each preset adds (labels it already has are kept as they are). */
    public const PRESETS = [
        'community' => [
            ['key' => 'friend', 'name' => 'Friend', 'plural' => 'Friends', 'color' => '#16a34a', 'icon' => 'heart', 'kind' => 'ask'],
            ['key' => 'mentor', 'name' => 'Mentor', 'plural' => 'Mentors', 'color' => '#b45309', 'icon' => 'star', 'kind' => 'ask'],
            ['key' => 'classmate', 'name' => 'Classmate', 'plural' => 'Classmates', 'color' => '#7c3aed', 'icon' => 'cap', 'kind' => 'ask'],
        ],
        'company' => [
            ['key' => 'colleague', 'name' => 'Colleague', 'plural' => 'Colleagues', 'color' => '#2b59c3', 'icon' => 'briefcase', 'kind' => 'ask'],
            ['key' => 'teammate', 'name' => 'Teammate', 'plural' => 'Teammates', 'color' => '#0f766e', 'icon' => 'users', 'kind' => 'ask'],
            ['key' => 'manager', 'name' => 'Manager', 'plural' => 'Managers', 'reverse_name' => 'Direct report', 'color' => '#b42318', 'icon' => 'shield', 'kind' => 'admin'],
        ],
    ];

    protected function getHeaderActions(): array
    {
        // The hero has the main one: a new label, or turning them on while they're off.
        return [
            Action::make('preset')->label('Use a preset')->color('gray')
                ->schema([Select::make('preset')->label('Preset')->required()->options([
                    'community' => 'Community: Friend, Mentor, Classmate (members ask, the other accepts)',
                    'company' => 'Company site: Colleague, Teammate, and Manager set by admins',
                ])])
                ->modalDescription('Adds the preset’s labels. Labels you already have stay as they are. Add departments yourself, as one-member labels.')
                ->action(function (array $data) {
                    $added = 0;
                    foreach (self::PRESETS[$data['preset']] ?? [] as $i => $label) {
                        $made = ConnectionLabel::query()->firstOrCreate(['key' => $label['key']], $label + ['position' => (int) ConnectionLabel::query()->max('position') + 1 + $i]);
                        $added += $made->wasRecentlyCreated ? 1 : 0;
                    }
                    Notification::make()->title($added === 0 ? 'You already have every label in it.' : ($added === 1 ? '1 label added.' : $added.' labels added.'))->success()->send();
                }),
            Action::make('defaults')->label('New members’ defaults')->color('gray')
                ->fillForm(fn () => ['messages_from' => (string) app(Settings::class)->get('connections.default_messages_from', 'everyone'), 'online_to' => (string) app(Settings::class)->get('connections.default_online_to', 'everyone')])
                ->schema([
                    Select::make('messages_from')->label('Who can message them')->required()->options(['everyone' => 'Everyone', 'following' => 'People they follow', 'connections' => 'Their connections', 'nobody' => 'Nobody new']),
                    Select::make('online_to')->label('Who sees them online')->required()->options(['everyone' => 'Everyone', 'connections' => 'Their connections', 'nobody' => 'Nobody']),
                ])
                ->modalDescription('For people who join from now on. Every member can change both in their settings.')
                ->action(function (array $data) {
                    app(Settings::class)->set('connections.default_messages_from', $data['messages_from']);
                    app(Settings::class)->set('connections.default_online_to', $data['online_to']);
                    Notification::make()->title('Saved.')->success()->send();
                }),
            app(Connections::class)->enabled() ? $this->toggleAction() : $this->createAction(),
        ];
    }

    public function createAction(): CreateAction
    {
        return CreateAction::make()->label('Add a label')
            ->mutateDataUsing(fn (array $data) => $data + ['key' => $this->key((string) $data['name']), 'position' => (int) ConnectionLabel::query()->max('position') + 1]);
    }

    public function toggleAction(): Action
    {
        $on = app(Connections::class)->enabled();

        return Action::make('toggle')->label($on ? 'Turn connections off' : 'Turn connections on')->color($on ? 'danger' : 'primary')
            ->requiresConfirmation()
            ->modalDescription($on ? 'Members keep following each other. “Add friend”, the tabs and the Friends feed go away; nothing already connected is lost, and turning it on again brings it all back.' : 'Members can connect again, with the labels below.')
            ->action(function () use ($on) {
                app(Settings::class)->set('connections.enabled', ! $on);
                Notification::make()->title($on ? 'Connections are off.' : 'Connections are on.')->success()->send();
                $this->redirect(ConnectionsResource::getUrl());
            });
    }

    protected function heroButton(): string
    {
        return app(Connections::class)->enabled() ? 'create' : 'toggle';
    }

    protected function hero(): Hero
    {
        $on = app(Connections::class)->enabled();
        $labels = Hero::number(fn () => app(Connections::class)->labels()->count());
        $made = Hero::count('connections', DB::table('connections')->where('status', 'accepted'));

        return new Hero('people', 'user-group', $on ? 'Members can connect' : 'Connections are off',
            $on ? 'Friends, colleagues, or any label you like.' : 'Members only follow each other. Nothing already connected is lost.',
            chip: $on ? ['ok', 'On'] : ['off', 'Off'],
            rings: [
                ['v' => Hero::short($labels), 't' => $labels === 1 ? 'label' : 'labels'],
                ['v' => Hero::short($made), 't' => $made === 1 ? 'connection made' : 'connections made'] + ($made === 0 ? ['c' => 'off'] : []),
            ]);
    }

    private function key(string $name): string
    {
        $base = Str::slug($name) ?: 'label';
        $key = Str::limit($base, 34, '');
        for ($i = 2; ConnectionLabel::query()->where('key', $key)->exists(); $i++) {
            $key = Str::limit($base, 34, '').'-'.$i;
        }

        return $key;
    }
}
