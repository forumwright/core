<?php

namespace Forumwright\Admin\Pages;

use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Members\Zones;
use Forumwright\Settings\Settings;
use Forumwright\Support\Pro;
use Forumwright\Update\Updates;
use Illuminate\Validation\ValidationException;

/**
 * Forumwright Pro: paste the license key from forumwright.com, see the plan, and which Pro features are on.
 *
 * @property-read Schema $form
 */
final class ProLicense extends Page implements HasSchemas
{
    use ChangesTheSite;
    use InteractsWithSchemas;

    protected string $view = 'forumwright::admin.pro';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $navigationLabel = 'Forumwright Pro';

    protected static ?string $title = 'Forumwright Pro';

    protected static ?string $slug = 'pro';

    protected static ?int $navigationSort = 93;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['key' => '']);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('License key')->schema([
                Textarea::make('key')->label('Paste your key')->rows(3)->helperText('From your account on forumwright.com. The key works for this site’s address only.'),
            ]),
        ])->statePath('data');
    }

    public function save(Settings $settings): void
    {
        $key = trim((string) ($this->form->getState()['key'] ?? ''));
        $pro = app(Pro::class);
        $said = Updates::latest()['keys'] ?? null; // what the last look for updates brought, or nothing when that's a while ago
        if ($key !== '' && (Pro::verify($key, (string) config('forumwright.pro_public_key'), (string) parse_url((string) config('app.url'), PHP_URL_HOST)) === null
            || ($said[Pro::fingerprint($key)] ?? $pro->heard($key) ?? PHP_INT_MAX) < now()->getTimestamp())) {
            throw ValidationException::withMessages(['data.key' => 'That key isn’t valid for this site, or it has run out.']);
        }
        $settings->set('pro.license', $key);
        if ($said !== null) {
            $pro->hear($said);
        }
        $this->wrote($key === '' ? 'site.license_removed' : 'site.license');
        $this->form->fill(['key' => '']);
        app()->forgetScopedInstances();
        Notification::make()->title($key === '' ? 'License removed.' : 'Pro is on.')->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $pro = app(Pro::class);

        return [
            'hero' => $this->hero($pro),
            'license' => $pro->license(),
            'here' => $pro->here(),
            'fixed' => $pro->here() && config('forumwright.pro') === 'all',
            'features' => collect(Pro::FEATURES)->mapWithKeys(fn (string $f) => [$f => $pro->has($f)]),
        ];
    }

    private static function day(int $at): string
    {
        return (string) Zones::atSite($at)?->toFormattedDateString();
    }

    private function hero(Pro $pro): Hero
    {
        $license = $pro->license();
        $all = count(Pro::FEATURES);
        $cut = ['v' => '0%', 't' => 'our cut of what you sell'];
        if (! $pro->here()) {
            return new Hero('money', 'sparkles', 'You’re on Forumwright Free', 'Pro doesn’t come with Composer yet. The zip file has it, and nothing gets lost on the way.',
                ['off', 'Free'], [['v' => '$0', 'c' => 'ok', 't' => 'for good'], $cut]);
        }
        if ($license === null) {
            $ended = $pro->ended();

            return new Hero('money', 'sparkles', 'You’re on Forumwright Free', $ended === null ? 'Everything you need to run a community is free, for good. Pro adds more.' : __('forumwright::admin.pro_ended', ['day' => self::day($ended)]),
                ['off', 'Free'], [['v' => '$0', 'c' => 'ok', 't' => 'for good'], $cut, ['v' => '+'.$all, 't' => 'features with Pro']]);
        }
        $on = count(array_filter(Pro::FEATURES, fn (string $f) => $pro->has($f)));
        $days = $license['expires'] ? max(0, (int) ceil(($license['expires'] - now()->getTimestamp()) / 86400)) : null;
        $plan = ucfirst($license['plan']).' plan'.($license['site'] ? ' for '.$license['site'] : '').'.';

        return new Hero('money', 'sparkles', 'Pro is on',
            match (true) {
                config('forumwright.pro') === 'all' => 'Every Pro feature is licensed on this site by its server settings.',
                $days === null => $plan,
                $license['early'] => __('forumwright::admin.pro_ends_early', ['day' => self::day((int) $license['expires'])]),
                default => $plan.' This key is valid until '.self::day((int) $license['expires']).'.',
            },
            $license['early'] ? ['wait', __('forumwright::admin.pro_ends', ['day' => self::day((int) $license['expires'])])] : ['ok', 'Active'], [
                ['v' => $on.'/'.$all, 'p' => intdiv(100 * $on, $all), 'c' => $on === $all ? 'ok' : '', 't' => 'Pro features on'],
                $cut,
                $days === null ? ['v' => '∞', 't' => 'no end date'] : ['v' => $days, 't' => $days === 1 ? 'day left on this key' : 'days left on this key'],
            ]);
    }
}
