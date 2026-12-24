<?php

namespace Forumwright\Admin\Resources\Connections;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Forumwright\Access\AccessResolver;
use Forumwright\Admin\Resources\Connections\Pages\ManageConnections;
use Forumwright\Models\ConnectionLabel;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/** Admin → Connections: the labels two members (or one) can have, the presets, and turning connections off. */
final class ConnectionsResource extends Resource
{
    protected static ?string $model = ConnectionLabel::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Connections';

    protected static ?string $modelLabel = 'label';

    protected static ?string $pluralModelLabel = 'connection labels';

    protected static ?string $slug = 'connections';

    protected static ?int $navigationSort = 7;

    public const KINDS = [
        'ask' => 'Asked and accepted',
        'admin' => 'Admins set it between two members',
        'member' => 'Admins set it on one member',
    ];

    public static function canViewAny(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'settings.manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(40)->helperText('One person: Friend, Colleague, Manager, Engineering.'),
            TextInput::make('plural')->required()->maxLength(40)->helperText('For the profile tab: Friends, Colleagues.'),
            ToggleButtons::make('kind')->label('How it’s set')->options(self::KINDS)->required()->default('ask')->live()->disabled(fn ($record) => $record !== null)
                ->helperText('Asked labels are what members pick from “Add friend ▾”. Admin labels are set from Admin → Members and members can’t change them. A one-member label is a department or team shown on their profile. It can’t change once the label exists.'),
            TextInput::make('reverse_name')->label('From the other side')->maxLength(40)->placeholder('Same both ways')
                ->helperText('For a label that reads differently from the other person: Manager / Direct report.')
                ->visible(fn ($get) => $get('kind') === 'admin'),
            ColorPicker::make('color')->required()->default('#2b59c3'),
            Select::make('icon')->required()->default('heart')->native(false)->allowHtml()
                ->options(collect(ConnectionLabel::ICONS)->mapWithKeys(fn ($i) => [$i => '<span style="display:inline-flex;gap:8px;align-items:center">'.view('forumwright::partials.connection-icon', ['icon' => $i, 'size' => 16])->render().' '.ucfirst($i).'</span>'])->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('position')
            ->defaultSort('position')
            ->columns([
                TextColumn::make('name')->label('Label')->weight('bold')
                    ->formatStateUsing(fn (string $state, ConnectionLabel $l) => new HtmlString('<span style="display:inline-flex;align-items:center;gap:10px"><span style="display:grid;place-items:center;width:30px;height:30px;border-radius:9px;background:'.e($l->color).';color:#fff">'
                        .view('forumwright::partials.connection-icon', ['icon' => $l->icon, 'size' => 15])->render().'</span>'.e($state).($l->reverse_name ? ' <span style="opacity:.65;font-weight:500">/ '.e($l->reverse_name).'</span>' : '').'</span>')),
                TextColumn::make('kind')->label('How it’s set')->badge()
                    ->formatStateUsing(fn (string $state) => self::KINDS[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'ask' ? 'success' : 'danger'),
                TextColumn::make('used')->label('In use')
                    ->getStateUsing(function (ConnectionLabel $l) {
                        static $counts = null; // every label's count, once for the whole table
                        $counts ??= DB::table('connections')->where('status', 'accepted')->groupBy('label_id')->selectRaw('label_id, count(*) as n')->pluck('n', 'label_id')->all()
                            + DB::table('member_labels')->groupBy('label_id')->selectRaw('label_id, count(*) as n')->pluck('n', 'label_id')->all();

                        $n = (int) ($counts[$l->id] ?? 0);

                        return number_format($n).' '.($l->kind === 'member' ? ($n === 1 ? 'member' : 'members') : ($n === 1 ? 'connection' : 'connections'));
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Every connection with this label goes too. Members aren’t told.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageConnections::route('/')];
    }
}
