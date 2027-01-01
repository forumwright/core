<?php

namespace Forumwright\Admin\Pages;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Reactions\Reactions;
use Forumwright\Settings\Settings;
use Illuminate\Support\HtmlString;

/**
 * Admin → Reactions: whether members can react, with which ones, and the two extras (a big one a day, exact words).
 *
 * @property-read Schema $form
 */
final class ReactionsAdmin extends Page implements HasSchemas
{
    use ChangesTheSite;
    use InteractsWithSchemas;

    protected string $view = 'forumwright::admin.site-settings';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static ?string $navigationLabel = 'Reactions';

    protected static ?string $title = 'Reactions';

    protected static ?string $slug = 'reactions';

    protected static ?int $navigationSort = 91;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(Reactions $reactions, Settings $settings): void
    {
        $this->form->fill([
            'on' => $reactions->on(),
            'set' => $reactions->set(),
            'big' => (bool) $settings->get('reactions.big', true),
            'words' => (bool) $settings->get('reactions.words', true),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $on = fn (Get $get) => (bool) $get('on');

        return $schema->components([
            Section::make()->schema([
                Toggle::make('on')->label('Members can react to posts and replies')->live()
                    ->helperText('Reactions say how something felt. Upvotes stay beside them: they say what’s useful, and decide the order. Turning this off hides every reaction; turning it on again brings them back.'),
                CheckboxList::make('set')->label('Which ones')->extraAttributes(['class' => 'fwa-level fwa-rx'])->visible($on)->required()->maxItems(Reactions::MAX_SET)->allowHtml()->columns(['default' => 2, 'md' => 5])
                    ->options(collect(Reactions::KINDS)->map(fn (string $color, string $kind) => new HtmlString('<span style="display:flex;align-items:center;gap:8px;line-height:1.15;font-weight:600">'.(($src = Reactions::art($kind)) ? '<img src="'.e($src).'" alt="" width="36" height="36">' : '').e(Reactions::name($kind)).'</span>'))->all())
                    ->helperText('Up to '.Reactions::MAX_SET.', so they fit on a phone. Taking one out keeps the ones already given.')
                    ->validationMessages(['max' => 'Pick '.Reactions::MAX_SET.' at most.', 'max_items' => 'Pick '.Reactions::MAX_SET.' at most.', 'required' => 'Pick at least one.']),
                Toggle::make('big')->label('A big one a day')->visible($on)
                    ->helperText('Press and hold a reaction for a big one. Every member has one a day, so it means something.'),
                Toggle::make('words')->label('React to exact words')->visible($on)
                    ->helperText('Select a few words in a post and react to just those. Off: the marks are hidden, not deleted.'),
            ]),
        ])->statePath('data');
    }

    public function save(Settings $settings): void
    {
        $data = $this->form->getState();
        $settings->set('reactions.on', (bool) $data['on']);
        if ($data['on']) { // hidden fields say nothing
            $settings->set('reactions.set', array_values(array_intersect(array_keys(Reactions::KINDS), (array) $data['set'])));
            $settings->set('reactions.big', (bool) $data['big']);
            $settings->set('reactions.words', (bool) $data['words']);
        }
        $this->wrote('site.reactions');
        Notification::make()->title('Saved.')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['hero' => $this->hero(app(Reactions::class))];
    }

    private function hero(Reactions $reactions): Hero
    {
        $all = count(Reactions::KINDS);
        if (! $reactions->on()) {
            return new Hero('content', 'face-smile', 'Reactions are off', 'The ones already given are kept for when you turn them on.',
                chip: ['off', 'Off'], rings: [['v' => $all, 'c' => 'off', 't' => 'ready to use']]);
        }
        $on = count($reactions->set());
        $top = Hero::number(fn () => $reactions->favorite());
        $big = $reactions->bigOn();

        return new Hero('content', 'face-smile', 'Members can react', 'A reaction says how a post felt. Upvotes still decide the order.',
            chip: ['ok', 'On'], rings: [
                ['v' => $on.'/'.$all, 'p' => intdiv(100 * $on, $all), 't' => 'reactions on'],
                ...($top === null ? [] : [['img' => Reactions::art($top), 'c' => 'ok fwa-rx', 't' => Reactions::name($top).' is used most lately']]),
                ['icon' => 'sparkles', 'c' => $big ? 'ok' : 'off', 't' => $big ? 'a big one a day' : 'no big ones'],
            ]);
    }
}
