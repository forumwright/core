<?php

namespace Forumwright\Admin\Resources\Tags;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Forumwright\Access\AccessResolver;
use Forumwright\Admin\Resources\Tags\Pages\ManageTags;
use Forumwright\Federation\SentNotes;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\TagMoves;
use Forumwright\Forum\TagPermissions;
use Forumwright\Helper\Setup;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Networks\Networks;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tags for the open forum: drag to order, a colour, an optional parent (one level), and three plain choices
 * for who can see the tag, start discussions in it and reply there.
 */
final class TagsResource extends Resource
{
    protected static ?string $model = Tag::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $navigationLabel = 'Tags';

    protected static ?string $modelLabel = 'tag';

    protected static ?string $slug = 'tags';

    protected static ?int $navigationSort = 5;

    public static function canViewAny(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'settings.manage');
    }

    /** @return array<string, string> */
    public static function levels(bool $withMembers = true): array
    {
        return array_filter([
            TagPermissions::EVERYONE => 'Everyone',
            TagPermissions::MEMBERS => $withMembers ? 'Members' : null,
            TagPermissions::STAFF => 'Staff',
            TagPermissions::ADMINS => 'Admins',
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Tag')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(60)->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, callable $set, ?Tag $record) => $record === null ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')->label('Address')->prefix('/t/')->required()->maxLength(60)->alphaDash()
                    ->unique(Tag::class, 'slug', ignoreRecord: true)->helperText('Lowercase letters, numbers and dashes.'),
                ColorPicker::make('color')->required()->default('#2b59c3'),
                Select::make('parent_id')->label('Inside')->placeholder('Top level')->live()->disabled(fn (?Tag $record) => self::closed($record))->dehydrated()
                    ->afterStateUpdated(fn (mixed $state, callable $set, ?Tag $record) => self::startFrom($record, $state, $set))
                    ->options(fn (?Tag $record) => self::places($record))
                    ->helperText('A tag inside another follows its permissions unless you change them here.'),
                TextInput::make('description')->maxLength(255)->columnSpanFull()->helperText('Shown at the top of the tag’s page and to search engines.'),
                Toggle::make('waits_for_answer')->label(__('forumwright::access.tag_waits'))->columnSpanFull()->helperText(__('forumwright::access.tag_waits_help')),
            ]),
            Toggle::make('own_permissions')->label('Its own permissions')
                ->helperText('Off: it uses the same permissions as the tag it’s inside.')
                ->visible(fn (callable $get) => filled($get('parent_id')))->live()->disabled(fn (?Tag $record) => self::closed($record))->dehydrated(),
            Section::make('Who can…')->columns(3)->description('Staff are the roles that can moderate posts, admins the ones that can manage roles. Everyone follows the site’s own permissions under Roles.')
                ->visible(fn (callable $get) => blank($get('parent_id')) || (bool) $get('own_permissions'))->schema([
                    ToggleButtons::make('perm_see')->label('See it')->options(self::levels())->default('everyone')->inline()->required()->live()
                        ->disabled(fn (?Tag $record) => self::closed($record, 'see'))->dehydrated(),
                    ToggleButtons::make('perm_start')->label('Start discussions')->options(self::levels(false))->default('everyone')->inline()->required()
                        ->disabled(fn (?Tag $record) => self::closed($record, 'start'))->dehydrated(),
                    ToggleButtons::make('perm_reply')->label('Reply')->options(self::levels(false))->default('everyone')->inline()->required()
                        ->disabled(fn (?Tag $record) => self::closed($record, 'reply'))->dehydrated(),
                ]),
            Text::make(__('forumwright::access.tag_unseen'))->color('gray')->columnSpanFull()->visible(fn (?Tag $record) => self::closed($record)),
            Text::make(fn (callable $get, ?Tag $record) => self::takesBack($get, $record))->color('warning')->columnSpanFull()
                ->visible(fn (callable $get, ?Tag $record) => self::takesBack($get, $record) !== ''),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('parent:id,name'))
            ->reorderable('position')
            ->defaultSort('position')
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('name')->searchable()->weight('bold')->wrap()
                    ->description(fn (Tag $t) => self::moving($t) ?? ($t->parent ? 'Inside '.$t->parent->name : null)),
                TextColumn::make('slug')->label('Address')->formatStateUsing(fn (string $state) => '/t/'.$state)->color('gray'),
                TextColumn::make('access')->label('Who can see · start · reply')->wrap()
                    ->getStateUsing(function (Tag $t) {
                        if ($t->parent_id !== null && ! $t->own_permissions) {
                            return 'Same as '.($t->parent->name ?? 'its parent');
                        }
                        static $all = null; // every tag's choices, once for the whole table
                        $all ??= app(TagPermissions::class)->readAll();

                        $levels = $all[$t->id] ?? ['see' => TagPermissions::EVERYONE];

                        return implode(' · ', array_map(fn (string $l) => self::levels()[$l], count(array_unique($levels)) === 1 ? array_unique($levels) : $levels));
                    }),
                TextColumn::make('discussions_count')->label('Discussions')->numeric()->sortable(),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data, Tag $record) => $data + self::permFields($record))
                    ->using(fn (Tag $record, array $data) => self::saving($record, $data)),
                // A tag with discussions asks where they go first: without a tag they'd have nowhere to live.
                DeleteAction::make()
                    ->modalDescription(fn (Tag $t) => self::beforeDeleting($t))
                    ->schema(fn (Tag $record) => self::whereTo($record))
                    ->using(fn (Tag $record, array $data) => self::deleting($record, $data))
                    ->successNotification(null)
                    ->disabled(fn (Tag $t) => self::closed($t) || self::busy($t))
                    ->tooltip(fn (Tag $t) => match (true) {
                        self::closed($t) => __('forumwright::access.tag_unseen'),
                        self::busy($t) => __('forumwright::access.tag_busy'),
                        default => null,
                    }),
            ])
            ->poll(fn () => app(TagAccess::class)->all()->contains(fn (Tag $t) => $t->moving_to !== null) ? '10s' : null);
    }

    /** "Moving 240 discussions to Gear", while it's being deleted. */
    private static function moving(Tag $tag): ?string
    {
        if ($tag->moving_to === null) {
            return null;
        }
        $n = app(TagMoves::class)->count($tag);

        return trans_choice('forumwright::access.tag_moving', $n, ['count' => number_format($n), 'tag' => app(TagAccess::class)->all()->get($tag->moving_to)?->name]);
    }

    private static function busy(Tag $tag): bool
    {
        return $tag->moving_to !== null || app(TagMoves::class)->awaits($tag);
    }

    private static function beforeDeleting(Tag $tag): string
    {
        $extras = $tag->discussions_count > 0 ? DB::table('post_tag')->where('tag_id', $tag->id)->where('is_primary', false)->count() : 0;
        $connected = app(Networks::class)->connectedTo($tag);
        $helper = app(Setup::class);

        return implode(' ', array_filter([
            $tag->children()->exists() ? __('forumwright::access.tag_delete_inside') : __('forumwright::access.tag_delete_sure'),
            $extras > 0 ? trans_choice('forumwright::access.tag_extras', $extras, ['count' => number_format($extras)]) : null,
            $connected !== [] ? __('forumwright::access.tag_move_connected', ['list' => implode(', ', $connected)]) : null,
            $helper->on() && $helper->answersIn($tag->id) ? __('forumwright::access.tag_delete_helper', ['helper' => $helper->name()]) : null,
        ]));
    }

    /** @return list<Component> */
    private static function whereTo(Tag $tag): array
    {
        $me = auth()->user();
        $n = app(TagMoves::class)->count($tag);
        if ($n === 0 || ! $me instanceof User) {
            return [];
        }
        $places = app(TagMoves::class)->places($me, $tag);
        $access = app(TagAccess::class);
        $seen = app(TagPermissions::class)->seenBy();
        $open = array_flip([TagPermissions::ADMINS, TagPermissions::STAFF, TagPermissions::MEMBERS, TagPermissions::EVERYONE]);
        $to = fn (callable $get): ?Tag => $places->get((int) $get('to'));
        // Rules made by hand have no place in that order, so what guests and new members can read counts too.
        $wider = fn (?Tag $a, ?Tag $b): bool => $a !== null && $b !== null && ($open[$seen[$a->id]] > $open[$seen[$b->id]]
            || ($access->canView(null, $a) && ! $access->canView(null, $b)) || ($access->openToRead($a) && ! $access->openToRead($b)));
        $back = fn (?Tag $t): int => $t !== null && $access->canView(null, $tag) && ! $access->canView(null, $t) ? app(SentNotes::class)->count($tag, alone: true) : 0;

        return [
            Select::make('to')->label(trans_choice('forumwright::access.tag_move_to', $n, ['count' => number_format($n)]))
                ->options($places->map(fn (Tag $t) => implode(' › ', array_map(fn (Tag $x) => $x->name, [...$access->above($me, $t), $t])))->all())
                ->required()->live()->searchable($places->count() > 10)
                ->validationMessages(['required' => __('forumwright::access.tag_move_pick')])
                ->helperText($places->isEmpty() ? __('forumwright::access.tag_move_none') : __('forumwright::access.tag_move_help')),
            Text::make(fn (callable $get) => __('forumwright::access.tag_move_opens', ['tag' => $to($get)?->name]))->color('warning')->visible(fn (callable $get) => $wider($to($get), $tag)),
            Text::make(fn (callable $get) => __('forumwright::access.tag_move_closes', ['tag' => $to($get)?->name]))->color('warning')->visible(fn (callable $get) => $wider($tag, $to($get))),
            Text::make(fn (callable $get) => trans_choice('forumwright::members.fed_takeback_place', $back($to($get)), ['count' => number_format($back($to($get)))]))->color('warning')->visible(fn (callable $get) => $back($to($get)) > 0),
        ];
    }

    /** @param array<string, mixed> $data */
    private static function deleting(Tag $tag, array $data): bool
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        $moves = app(TagMoves::class);
        $to = blank($data['to'] ?? null) ? null : Tag::query()->find((int) $data['to']);
        $n = $moves->count($tag);
        try {
            $gone = $moves->delete($me, $tag, $to);
        } catch (AuthorizationException|ValidationException $e) {
            Notification::make()->title(__('forumwright::access.not_allowed'))->body($e->getMessage())->danger()->send();
            throw new Halt;
        }
        $said = Notification::make()->success();
        match (true) {
            ! $gone => $said->title(__('forumwright::access.tag_deleting', ['tag' => $to?->name]))->body(__('forumwright::access.tag_deleting_body')),
            $n > 0 => $said->title(trans_choice('forumwright::access.tag_deleted_moved', $n, ['count' => number_format($n), 'tag' => $to?->name])),
            default => $said->title(__('forumwright::access.tag_deleted')),
        };
        $said->send();

        return true;
    }

    /** @return array<int, string> the top-level tags, and where it is now: an imported one can be deeper */
    private static function places(?Tag $tag): array
    {
        $tags = Tag::query()->with('parent')->where(fn ($q) => $q->whereNull('parent_id')->when($tag?->parent_id, fn ($q, int $id) => $q->orWhere('id', $id)))
            ->when($tag, fn ($q) => $q->where('id', '!=', $tag->id))->orderBy('position')->orderBy('name')->get();

        return $tags->mapWithKeys(fn (Tag $t) => [$t->id => ($t->parent ? $t->parent->name.' › ' : '').$t->name])->all();
    }

    /** A new tag's own permissions start from those of the tag it goes in, not from "Everyone". */
    private static function startFrom(?Tag $tag, mixed $parentId, callable $set): void
    {
        if ($tag === null && filled($parentId) && ($parent = Tag::query()->find((int) $parentId)) !== null) {
            foreach (app(TagPermissions::class)->counting($parent) as $choice => $level) {
                $set('perm_'.$choice, $level);
            }
        }
    }

    /** Not theirs to change: a tag they can't see, or a choice in it they don't have themselves. */
    private static function closed(?Tag $tag, string $choice = 'see'): bool
    {
        $me = auth()->user();

        return $tag !== null && (! $me instanceof User || ! app(TagPermissions::class)->mayTouch($me, $tag, $choice));
    }

    /** Saving this hides the tag from guests: what went out to other servers is taken back. Says so first. */
    private static function takesBack(callable $get, ?Tag $tag): string
    {
        if ($tag === null || ! app(TagAccess::class)->canView(null, $tag)) {
            return '';
        }
        $parent = blank($get('parent_id')) || (bool) $get('own_permissions') ? null : Tag::query()->find((int) $get('parent_id'));
        $open = $parent === null ? $get('perm_see') === TagPermissions::EVERYONE : app(TagAccess::class)->canView(null, $parent);
        $n = $open ? 0 : app(SentNotes::class)->count($tag);

        return $n === 0 ? '' : trans_choice('forumwright::members.fed_takeback_place', $n, ['count' => number_format($n)]);
    }

    /** @return array<string, string|bool> */
    public static function permFields(Tag $tag): array
    {
        $now = app(TagPermissions::class)->counting($tag); // what counts now: moving it or giving it its own opens nothing by itself

        return ['perm_see' => $now['see'], 'perm_start' => $now['start'], 'perm_reply' => $now['reply'], 'own_permissions' => $tag->own_permissions];
    }

    /**
     * From the form: what somebody may not change is said, and the form stays open.
     *
     * @param  array<string, mixed>  $data
     */
    public static function saving(?Tag $tag, array $data): Tag
    {
        try {
            return self::save($tag, $data);
        } catch (AuthorizationException $e) {
            Notification::make()->title(__('forumwright::access.not_allowed'))->body($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }

    /** @param array<string, mixed> $data */
    public static function save(?Tag $tag, array $data): Tag
    {
        $perms = ['see' => (string) ($data['perm_see'] ?? 'everyone'), 'start' => (string) ($data['perm_start'] ?? 'everyone'), 'reply' => (string) ($data['perm_reply'] ?? 'everyone')];
        $own = blank($data['parent_id'] ?? null) || (bool) ($data['own_permissions'] ?? false);
        unset($data['perm_see'], $data['perm_start'], $data['perm_reply'], $data['own_permissions']);
        $me = auth()->user();
        $parentId = blank($data['parent_id'] ?? null) ? null : (int) $data['parent_id'];
        if ($me instanceof User && ($own || $tag !== null)) { // a new tag that goes by its parent's gives nobody anything
            app(TagPermissions::class)->mayChange($me, $tag ?? (new Tag)->forceFill(['parent_id' => $parentId, 'own_permissions' => false]), $own ? $perms : null, $parentId);
        }
        $tag ??= new Tag;
        $tag->fill($data);
        if (! $tag->exists) {
            $tag->position = (int) Tag::query()->max('position') + 1;
        }
        DB::transaction(function () use ($tag, $me, $own, $perms): void { // checked above, against the place it had
            $tag->save();
            if ($me instanceof User && $own) {
                app(TagPermissions::class)->write($me, $tag, $perms, checked: true);
            } elseif ($me instanceof User) {
                app(TagPermissions::class)->followParent($me, $tag, checked: true);
            }
        });

        return $tag;
    }

    public static function getPages(): array
    {
        return ['index' => ManageTags::route('/')];
    }
}
