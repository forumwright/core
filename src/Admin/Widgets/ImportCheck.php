<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Admin\Pages\Import;
use Forumwright\Import\ImportedAreas;
use Forumwright\Models\User;

/** For the owner, until it's been looked at: tags an older version imported without asking who could read them there. */
final class ImportCheck extends Widget
{
    protected static ?int $sort = -20;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'forumwright::admin.widgets.import-check';

    public static function canView(): bool
    {
        return Import::canAccess() && ImportedAreas::unchecked()->isNotEmpty();
    }

    public function checked(): void
    {
        $me = auth()->user();
        abort_unless($me instanceof User && Import::canAccess(), 403);
        ImportedAreas::check($me);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['unchecked' => ImportedAreas::unchecked()];
    }
}
