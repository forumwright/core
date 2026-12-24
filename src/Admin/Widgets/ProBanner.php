<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Admin\Pages\ProLicense;
use Forumwright\Support\Pro;
use Illuminate\Support\Facades\Cache;

/** On a Free install: what Pro adds. "Not now" hides it for three weeks, then it comes back. */
final class ProBanner extends Widget
{
    public const DAYS = 21;

    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'forumwright::admin.widgets.pro-banner';

    public bool $hidden = false;

    public static function canView(): bool
    {
        return ProLicense::canAccess() && app(Pro::class)->here() && ! app(Pro::class)->active() && ! Cache::has(self::key());
    }

    public function dismiss(): void
    {
        Cache::put(self::key(), true, now()->addDays(self::DAYS));
        $this->hidden = true;
    }

    private static function key(): string
    {
        return 'forumwright:pro-banner-hidden:'.(int) auth()->id();
    }
}
