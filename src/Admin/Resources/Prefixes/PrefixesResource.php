<?php

namespace Forumwright\Admin\Resources\Prefixes;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Forumwright\Access\AccessResolver;
use Forumwright\Admin\Resources\Prefixes\Pages\ManagePrefixes;
use Forumwright\Models\Prefix;
use Forumwright\Models\Tag;
use Forumwright\Models\User;

/** Prefixes in front of a discussion's title: [Question], [Guide], [Solved]. */
final class PrefixesResource extends Resource
{
    protected static ?string $model = Prefix::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookmark;

    protected static ?string $navigationLabel = 'Prefixes';

    protected static ?string $modelLabel = 'prefix';

    protected static ?string $pluralModelLabel = 'prefixes';

    protected static ?string $slug = 'prefixes';

    protected static ?int $navigationSort = 6;

    public static function canViewAny(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'settings.manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('label')->required()->maxLength(30),
            ColorPicker::make('color')->required()->default('#475569'),
            Select::make('tag_ids')->label('Only in these tags')->multiple()->placeholder('Every tag')
                ->options(fn () => Tag::query()->orderBy('position')->orderBy('name')->pluck('name', 'id')->all()),
            Toggle::make('staff_only')->label('Only staff can use it')->helperText('Staff are the roles that can moderate posts there.'),
            Toggle::make('marks_solved')->label('Set it automatically when a best answer is picked')
                ->helperText('Use it for one prefix, such as “Solved”. Members can’t pick it themselves.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('position')
            ->defaultSort('position')
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('label')->weight('bold')->searchable(),
                TextColumn::make('where')->label('Tags')
                    ->getStateUsing(function (Prefix $p) {
                        static $names = null; // every tag's name, once for the whole table
                        $names ??= Tag::query()->orderBy('position')->orderBy('name')->pluck('name', 'id')->all();
                        $ids = array_map('intval', $p->tag_ids ?? []);

                        return $ids === [] ? 'Every tag' : implode(', ', array_values(array_intersect_key($names, array_flip($ids))));
                    }),
                IconColumn::make('staff_only')->label('Staff only')->boolean(),
                IconColumn::make('marks_solved')->label('On best answer')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePrefixes::route('/')];
    }
}
