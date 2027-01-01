<?php

namespace Forumwright\Admin\Pages;

use Closure;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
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
use Forumwright\Members\Pictures;
use Forumwright\Models\User;
use Forumwright\Settings\BrandIcons;
use Forumwright\Settings\SafeSvg;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Forumwright\View\Beside;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Appearance: the accent colour, light or dark, corners, header, fonts, logo and icon, with a live preview of the
 * real site beside the form. Nobody else sees a change until it's saved.
 *
 * @property-read Schema $form
 */
final class Appearance extends Page implements HasSchemas
{
    use ChangesTheSite;
    use InteractsWithSchemas;

    protected string $view = 'forumwright::admin.appearance';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static ?string $navigationLabel = 'Appearance';

    protected static ?string $title = 'Appearance';

    protected static ?string $slug = 'appearance';

    protected static ?int $navigationSort = 91;

    /**
     * More tabs on this one Appearance page: the menu builder, and Pro adds "Advanced", the theme editor. Each is a Filament page that
     * isn't in the menu itself: the menu shows Appearance, highlighted on any of its tabs.
     *
     * @var list<array{page: class-string<Page>, label: string, badge?: string}>
     */
    public static array $tabs = [['page' => MenuAdmin::class, 'label' => 'Menu']];

    /** @var (Closure(): array{changed: bool, font: ?string})|null what another tab adds to the look: Pro's theme editor sets it */
    public static ?Closure $more = null;

    /** Both tabs show the same one: the look everyone has now, not the draft. */
    public static function hero(): Hero
    {
        $v = Hero::number(fn () => app(Theme::class)->values()) ?? Theme::clean([]);
        $more = Hero::number(fn () => (self::$more)?->__invoke());
        $own = $more['font'] ?? null;
        $changed = array_diff_assoc($v, Theme::clean([])) !== [] || ($more['changed'] ?? false);
        $serif = $own === null && $v['font'] === 'editorial';

        return new Hero('site', 'paint-brush', $changed ? 'Your own look is live' : 'Forumwright’s own look',
            'Changes show in the preview first. Everyone sees them when you save.',
            chip: $changed ? ['ok', 'Your own look'] : null,
            rings: [
                ['dot' => $v['accent'], 't' => 'accent color'],
                ['v' => 'Aa', 'serif' => $serif, 't' => $own ?? ['editorial' => 'Editorial fonts', 'friendly' => 'Nunito', 'instrument-sans' => 'Instrument Sans'][$v['font']] ?? 'each device’s own font'],
                ['icon' => ['light' => 'sun', 'dark' => 'moon'][$v['scheme']] ?? 'device-phone-mobile', 't' => ['light' => 'always light', 'dark' => 'always dark'][$v['scheme']] ?? 'light or dark, like the device'],
            ]);
    }

    /** @param class-string<Page> $page */
    public static function addTab(string $page, string $label, ?string $badge = null): void
    {
        self::$tabs = array_values(array_filter(self::$tabs, fn ($t) => $t['page'] !== $page));
        self::$tabs[] = array_filter(['page' => $page, 'label' => $label, 'badge' => $badge]);
    }

    /** @return list<array{label: string, url: string, active: bool, badge: ?string}> the tab strip, only when there's more than one tab */
    public static function tabStrip(string $current): array
    {
        $tabs = array_values(array_filter(self::$tabs, fn ($t) => Route::has($t['page']::getRouteName()) && $t['page']::canAccess())); // a tab without its page is left out: its address alone would take this page down
        if ($tabs === []) {
            return [];
        }

        return [
            ['label' => 'Basics', 'url' => self::getUrl(), 'active' => $current === self::class, 'badge' => null],
            ...array_map(fn ($t) => ['label' => $t['label'], 'url' => $t['page']::getUrl(), 'active' => $current === $t['page'], 'badge' => $t['badge'] ?? null], $tabs),
        ];
    }

    /** @return list<string> */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [self::getRouteName(), ...array_map(fn ($t) => $t['page']::getRouteName(), self::$tabs)];
    }

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(Theme $theme): void
    {
        $this->form->fill(Theme::clean(array_merge($theme->values(), ['logo' => app(Settings::class)->get('theme.logo'), 'logo_dark' => app(Settings::class)->get('theme.logo_dark')])) + ['door_look' => app(Settings::class)->get('door.look') ?? 'house', 'door_picture' => app(Settings::class)->get('door.picture'), 'door_who' => (bool) app(Settings::class)->get('door.who', true)] + ['share_image' => app(Settings::class)->get('site.share_image')]);
        $this->preview();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Color and light')->schema([
                ColorPicker::make('accent')->label('Accent color')->helperText('Buttons, links and highlights. Its light and dark shades are worked out for you, dark enough (or light enough) to read.')->regex('/^#[0-9a-fA-F]{6}$/')->required()->live(debounce: 300),
                ToggleButtons::make('scheme')->label('Light or dark')->options(['auto' => 'Follow the device', 'light' => 'Always light', 'dark' => 'Always dark'])->inline()->required()->live(),
            ]),
            Section::make('Shape and type')->schema([
                ToggleButtons::make('corners')->label('Corners')->options(['sharp' => 'Sharp', 'soft' => 'Soft', 'round' => 'Round'])->inline()->required()->live(),
                ToggleButtons::make('header')->label('Header')->options(['plain' => 'Plain', 'brand' => 'Accent color', 'dark' => 'Dark'])->inline()->required()->live(),
                Radio::make('font')->label('Fonts')->options([
                    'system' => 'Each device’s own font',
                    'instrument-sans' => 'Instrument Sans',
                    'editorial' => 'Editorial',
                    'friendly' => 'Friendly',
                ])->descriptions([
                    'system' => 'What people read everywhere else on their phone or computer (the default). The fastest: nothing to download.',
                    'instrument-sans' => 'Clean and modern. No Greek, Russian or Vietnamese letters: those show in each device’s own font.',
                    'editorial' => 'Source Serif headings over Instrument Sans: for long reads. No Greek, Russian or Vietnamese letters in Instrument Sans: those show in each device’s own font.',
                    'friendly' => 'Nunito: rounded and warm. No Greek letters: those show in each device’s own font.',
                ])->required()->live(),
            ]),
            Section::make('Logo, icon and share picture')->schema([
                self::keeps('theme.logo', FileUpload::make('logo'))->label('Logo')->helperText('Shown in the header. A wide PNG, SVG or WebP, about 4 times as wide as tall. Empty: your community’s name.')
                    ->disk('public')->directory('branding/logos')->image()->acceptedFileTypes(['image/png', 'image/svg+xml', 'image/webp', 'image/jpeg'])->maxSize(1024),
                self::keeps('theme.logo_dark', FileUpload::make('logo_dark'))->label('Logo on dark')->helperText('For dark mode and a dark or colored header. Empty: the same logo.')
                    ->disk('public')->directory('branding/logos')->image()->acceptedFileTypes(['image/png', 'image/svg+xml', 'image/webp', 'image/jpeg'])->maxSize(1024),
                FileUpload::make('icon_upload')->label('Icon')->helperText('A square picture, at least 512 by 512. The browser tab icon, the home-screen app icon and the splash screen are made from it.')
                    ->disk('local')->directory('branding-uploads')->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(4096),
                self::keeps('site.share_image', FileUpload::make('share_image'))->label('Share picture')->helperText('What a link to your community shows on Discord, Slack, Facebook, X and in messages. 1200 by 630 (it’s cropped to that). Empty: one made from your name, tagline, color and icon.')
                    ->disk('public')->directory('branding/share')->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(4096)
                    ->imageAspectRatio('1200:630')->imageResizeMode('cover')->imageResizeTargetWidth('1200')->imageResizeTargetHeight('630'),
            ]),
            Section::make('Signing in and joining')->description('What people see beside the form.')->schema([
                Radio::make('door_look')->label('Beside the form')->options(['house' => 'The house', 'picture' => 'Your own picture', 'color' => 'Only your color'])->descriptions([
                    'house' => 'Drawn in your color, with your icon on its sign.', 'picture' => 'Upload one below. It gets a little darker at the top, so your name can be read.', 'color' => 'Calm and plain.',
                ])->required()->live(),
                self::keeps('door.picture', FileUpload::make('door_picture'))->label('Your picture')->helperText('At least 1400 pixels wide. On phones only a strip of it shows.')->visible(fn (Get $get): bool => $get('door_look') === 'picture')
                    ->disk('public')->directory('branding/door')->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(4096)->requiredIf('door_look', 'picture'),
                Toggle::make('door_who')->label('Show who’s here')->helperText('Five of your newest members, and how many there are. Never on a closed community, and not when “Newest members” is off in Site settings.'),
            ]),
        ])->statePath('data');
    }

    /** An upload field that may hold on to the picture saved now. */
    private static function keeps(string $setting, FileUpload $field): FileUpload
    {
        return $field->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => $file === app(Settings::class)->get($setting))
            ->saveUploadedFileUsing(function (FileUpload $component, TemporaryUploadedFile $file): string {
                if (! str_contains((string) $file->getMimeType(), 'svg')) {
                    $path = Pictures::kept('public', $component->saveUploadedFile($file), $file, $component->getStatePath());
                    if (($bare = Pictures::bare($saved = (string) Storage::disk('public')->get($path))) !== $saved) {
                        Pictures::keep('public', $path, $bare, $component->getStatePath()); // a photo's file says where it was taken
                    }

                    return $path;
                }
                // An SVG can carry scripts: only its drawing is kept.
                $svg = SafeSvg::clean((string) $file->get()) ?? throw ValidationException::withMessages([$component->getStatePath() => 'We couldn’t read that SVG. Export it again as a plain SVG, or use a PNG.']);
                $path = $component->getDirectory().'/'.Str::random(40).'.svg';
                Pictures::keep('public', $path, $svg, $component->getStatePath());

                return $path;
            });
    }

    /** Every change goes to the preview at once (and only there). */
    public function updated(string $name): void
    {
        if (str_starts_with($name, 'data.')) {
            $this->preview();
        }
    }

    public function save(Settings $settings, Theme $theme, BrandIcons $icons): void
    {
        $data = $this->form->getState();
        $clean = Theme::clean($data);
        foreach (['accent', 'scheme', 'corners', 'header', 'font', 'logo', 'logo_dark'] as $k) {
            $settings->set('theme.'.$k, $clean[$k]);
        }
        $settings->set('door.look', in_array($data['door_look'] ?? null, Beside::LOOKS, true) ? $data['door_look'] : 'house');
        $settings->set('door.who', (bool) ($data['door_who'] ?? true));
        $picture = is_string($data['door_picture'] ?? null) && $data['door_picture'] !== '' ? $data['door_picture'] : null;
        $oldPicture = $settings->get('door.picture');
        if (array_key_exists('door_picture', $data) && $picture !== $oldPicture) { // not there while another look is chosen: the picture is kept for later
            $settings->set('door.picture', $picture);
            if (is_string($oldPicture) && str_starts_with($oldPicture, 'branding/door/')) {
                Storage::disk('public')->delete($oldPicture);
            }
        }
        $share = is_string($data['share_image'] ?? null) && $data['share_image'] !== '' ? $data['share_image'] : null;
        $oldShare = $settings->get('site.share_image');
        if ($share !== $oldShare) {
            $settings->set('site.share_image', $share);
            if (is_string($oldShare) && $oldShare !== '' && str_starts_with($oldShare, 'branding/share/')) {
                Storage::disk('public')->delete($oldShare);
            }
        }
        if (! empty($data['icon_upload'])) {
            $old = $settings->get('theme.icon');
            $settings->set('theme.icon', $icons->make(Storage::disk('local')->path((string) $data['icon_upload']), $theme->palette()['light']['accent']));
            Storage::disk('local')->delete((string) $data['icon_upload']);
            $icons->forget(is_string($old) ? $old : null);
            $this->data['icon_upload'] = null;
        }
        Cache::forget(Theme::previewKey($this->me()));
        $this->wrote('site.look');
        Notification::make()->title('Saved. Everyone sees the new look now.')->success()->send();
        $this->dispatch('fw-theme-preview');
        $this->dispatch('fw-share-picture');
    }

    public function resetIcon(Settings $settings, BrandIcons $icons): void
    {
        $old = $settings->get('theme.icon');
        $settings->set('theme.icon', null);
        $icons->forget(is_string($old) ? $old : null);
        $this->wrote('site.look');
        Notification::make()->title('Back to the Forumwright icon.')->success()->send();
        $this->dispatch('fw-share-picture');
    }

    /** @return array<string, mixed> */
    public function getViewData(): array
    {
        $draft = Theme::clean((array) $this->data);

        return ['hero' => self::hero(), 'contrast' => self::contrastFor($draft['accent']), 'hasIcon' => app(Settings::class)->get('theme.icon') !== null];
    }

    /** @return array{light: string, dark: string, lightRatio: float, darkRatio: float, changed: bool} */
    private static function contrastFor(string $accent): array
    {
        $p = Theme::paletteOf($accent);

        return ['light' => $p['light']['accent'], 'dark' => $p['dark']['accent'], 'lightRatio' => $p['contrast']['light'], 'darkRatio' => $p['contrast']['dark'], 'changed' => $p['light']['accent'] !== strtolower($accent)];
    }

    private function preview(): void
    {
        $draft = (array) $this->data;
        unset($draft['icon_upload']);
        // The field holds its logo in a list. One that isn't saved yet lives in Livewire's temporary folder: the preview keeps the saved one.
        $unsaved = [];
        foreach (['logo', 'logo_dark'] as $k) {
            $logo = is_array($draft[$k] ?? null) ? Arr::first($draft[$k]) : ($draft[$k] ?? null);
            $draft[$k] = $logo;
            if ($logo !== null && ! is_string($logo)) {
                $unsaved[$k] = true;
            }
        }
        Cache::put(Theme::previewKey($this->me()), array_diff_key(Theme::clean($draft), $unsaved), now()->addHours(2));
        $this->dispatch('fw-theme-preview');
    }

    private function me(): User
    {
        /** @var User $me */
        $me = auth()->user();

        return $me;
    }
}
