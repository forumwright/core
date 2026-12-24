<?php

namespace Forumwright\Admin\Resources\Tags\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Forumwright\Admin\HasHero;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Resources\Tags\TagsResource;
use Forumwright\Models\Post;
use Forumwright\Models\Tag;

final class ManageTags extends ManageRecords
{
    use HasHero;

    protected static string $resource = TagsResource::class;

    public function createAction(): CreateAction
    {
        return CreateAction::make()->label('New tag')->using(fn (array $data) => TagsResource::saving(null, $data));
    }

    protected function heroButton(): string
    {
        return 'create';
    }

    protected function hero(): Hero
    {
        $tags = Hero::count('tags', Tag::query());
        $filed = Hero::count('discussions', Post::query()->whereNull('group_id')->whereNull('hidden_at'));

        return new Hero('content', 'tag', 'Where discussions are filed', 'Each tag decides who can see it, start and reply.', rings: [
            ['v' => Hero::short($tags), 't' => $tags === 1 ? 'tag' : 'tags'],
            ['v' => Hero::short($filed), 't' => $filed === 1 ? 'discussion' : 'discussions'] + ($filed === 0 ? ['c' => 'off'] : []),
        ]);
    }
}
