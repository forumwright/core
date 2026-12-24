<?php

namespace Forumwright\Admin\Resources\Prefixes\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Forumwright\Admin\HasHero;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Resources\Prefixes\PrefixesResource;
use Forumwright\Models\Prefix;

final class ManagePrefixes extends ManageRecords
{
    use HasHero;

    protected static string $resource = PrefixesResource::class;

    public function createAction(): CreateAction
    {
        return CreateAction::make()->label('New prefix');
    }

    protected function heroButton(): string
    {
        return 'create';
    }

    protected function hero(): Hero
    {
        $n = Hero::count('prefixes', Prefix::query());

        return new Hero('content', 'bookmark', 'Labels in front of a title', 'They show at a glance what a discussion is.', rings: [
            ['v' => Hero::short($n), 't' => $n === 1 ? 'prefix' : 'prefixes'],
        ]);
    }
}
