<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Door\Door;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Knowledge\Articles;
use Forumwright\Knowledge\Sections;
use Forumwright\Models\Group;
use Forumwright\Models\KbSection;
use Forumwright\Models\Page;
use Forumwright\Models\Post;
use Forumwright\Pages\OwnAddress;
use Forumwright\Pages\Pages;
use Forumwright\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** robots.txt and sitemap.xml, from the app so they follow the indexing switch. */
class SeoController
{
    /** The most addresses one sitemap file may hold (sitemaps.org). */
    private const LIMIT = 50000;

    /** Post numbers in one part. */
    private const PART = 5000;

    public function robots(): Response
    {
        $lines = config('forumwright.indexing')
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /messages', 'Disallow: /settings', 'Disallow: /login', 'Disallow: /register', '', 'Sitemap: '.route('forumwright.sitemap')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * The home page and the lists every page links to, and what a guest may open: tags and their discussions, public groups and their threads. Up to PART posts it's one file; past that,
     * an index of parts, each covering PART post numbers, so no request ever reads more than that.
     */
    public function sitemap(Request $request, TagAccess $tagAccess, GroupAccess $groupAccess, Articles $articles): Response
    {
        if (($door = app(Door::class))->closed()) {
            $open = $door->waiting() ? [] : [route('forumwright.home'), ...app(Pages::class)->open()->where('kind', 'page')->where('open_when_closed', true)->where('noindex', false)->orderBy('id')->get(['id', 'kind', 'slug'])->map(fn (Page $p): string => $p->url())->all()];

            return $this->xml('urlset', implode('', array_map(fn (string $url): string => '<url><loc>'.htmlspecialchars($url, ENT_XML1)."</loc></url>\n", $open)));
        }
        $parts = (int) ceil(((int) Post::query()->max('id')) / self::PART);
        $part = $request->query('part') === null ? null : $request->integer('part');
        abort_if($part !== null && ($part < 0 || $part > $parts), 404);
        if ($part === null && $parts > 1) {
            $xml = '';
            foreach (range(0, $parts) as $n) {
                $xml .= '<sitemap><loc>'.route('forumwright.sitemap', ['part' => $n]).'</loc></sitemap>'."\n";
            }

            return $this->xml('sitemapindex', $xml);
        }

        $xml = '';
        $add = function (string $address, ?Carbon $modified) use (&$xml): void {
            $xml .= '<url><loc>'.htmlspecialchars($address, ENT_XML1).'</loc>'.($modified ? '<lastmod>'.$modified->toAtomString().'</lastmod>' : '').'</url>'."\n";
        };
        $tags = $tagAccess->visible(null); // as a guest sees them
        [$groups, $closed] = Group::query()->where('visibility', Group::PUBLIC)->orderBy('id')->get(['id', 'name', 'slug', 'visibility', 'updated_at'])
            ->partition(fn (Group $g) => $groupAccess->canView(null, $g));
        if ($part === null || $part === 0) {
            if (HomeController::front(app(Settings::class)) !== 'page') {
                $add(route('forumwright.home'), null); // a built one is with the pages, unless search engines are asked to leave it out
            }
            $add(route('forumwright.groups'), null);
            $built = $this->builtPages($add);
            foreach ($tags as $tag) {
                $add(route('forumwright.tags.show', $tag->slug), $tag->last_posted_at ?? $tag->updated_at);
            }
            foreach ($groups->take(max(0, self::LIMIT - $tags->count() - 2 - $built)) as $group) {
                $add(route('forumwright.groups.show', $group->slug), $group->updated_at);
            }
            if (app(Sections::class)->shown(null)) {
                $add(route('forumwright.kb'), null);
                $read = $articles->readable(null)->orderBy('id')->limit(10000)->get(['id', 'title', 'section_id', 'changed_at']);
                foreach ($articles->open(null)->filter(fn (KbSection $s) => $read->contains('section_id', $s->id)) as $section) {
                    $add($section->url(), $section->updated_at);
                }
                foreach ($read as $article) {
                    $add($article->url(), $article->changed_at);
                }
            }
        }
        if ($part !== 0) {
            $to = ($part ?? 1) * self::PART;
            $posts = Post::query()->leftJoin('groups', 'groups.id', '=', 'posts.group_id')->whereNull('posts.hidden_at')
                ->where('posts.id', '>', $to - self::PART)->where('posts.id', '<=', $to)
                ->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('groups.visibility', Group::PUBLIC)->whereNotIn('posts.group_id', $closed->modelKeys())->where('posts.kind', 'thread'))
                    ->orWhere(fn (Builder $q) => $q->whereNull('posts.group_id')->whereIn('posts.main_tag_id', $tags->keys()->all() ?: [0])))
                ->orderByDesc('posts.id')->get(['posts.id', 'posts.title', 'posts.updated_at', 'posts.last_reply_at', 'groups.slug as group_slug']);
            foreach ($posts as $p) {
                $name = $p->id.'-'.$p->slug();
                $group = $p->getAttribute('group_slug');
                $add($group === null ? route('forumwright.discussions.show', $name) : route('forumwright.posts.show', ['group' => $group, 'post' => $name]), $p->last_reply_at ?? $p->updated_at);
            }
        }

        return $this->xml('urlset', $xml);
    }

    /** Built pages anyone may open, asked for only when there are some. Returns how many. */
    private function builtPages(\Closure $add): int
    {
        $index = app(Pages::class)->index();
        $ids = array_values(array_diff($index['map'], app(OwnAddress::class)->all())); // one on another address is in that address's own list (AnswerOwnAddress)
        if ($index['home'] !== null && HomeController::front(app(Settings::class)) === 'page') {
            $ids[] = $index['home'];
        }
        if ($ids === []) {
            return 0;
        }
        $pages = Page::query()->whereIn('id', $ids)->whereNotNull('published_at')->where('audience', 'everyone')->where('noindex', false)->orderBy('id')->get(['id', 'kind', 'slug', 'updated_at']);
        foreach ($pages as $page) {
            $add($page->url(), $page->updated_at);
        }

        return $pages->count();
    }

    /** The list of another address that has built pages of its own (Pages\OwnAddress). */
    public function elsewhere(string $origin): Response
    {
        $ids = array_values(array_filter(app(OwnAddress::class)->all(), fn (string $at): bool => OwnAddress::origin($at) === $origin, ARRAY_FILTER_USE_KEY));
        $pages = Page::query()->whereIn('id', $ids)->whereNotNull('published_at')->where('audience', 'everyone')->where('noindex', false)->orderBy('id')->get(['id', 'kind', 'slug', 'updated_at']);

        return $this->xml('urlset', $pages->map(fn (Page $p): string => '<url><loc>'.htmlspecialchars($p->url(), ENT_XML1).'</loc>'.($p->updated_at === null ? '' : '<lastmod>'.$p->updated_at->toAtomString().'</lastmod>')."</url>\n")->implode(''));
    }

    private function xml(string $root, string $rows): Response
    {
        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n<{$root} xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n{$rows}</{$root}>\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
