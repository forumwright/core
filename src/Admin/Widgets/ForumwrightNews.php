<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Admin\News;

/** Announcements from Forumwright, like Flarum's dashboard news. */
final class ForumwrightNews extends Widget
{
    protected static ?int $sort = 4;

    protected static bool $isLazy = false;

    protected string $view = 'forumwright::admin.widgets.news';

    /** @return array{items: list<array{title: string, url: string, summary: string, date: ?string}>, at: ?int} */
    public function news(): array
    {
        return app(News::class)->get();
    }
}
