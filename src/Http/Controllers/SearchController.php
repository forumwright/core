<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Forum\TagAccess;
use Forumwright\Knowledge\Articles;
use Forumwright\Models\User;
use Forumwright\Search\Filters;
use Forumwright\Search\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class SearchController extends Controller
{
    /** Articles above the posts, before "See all". */
    private const ARTICLES = 4;

    public function index(Request $request, Search $search, TagAccess $tags, Articles $kb): View
    {
        $viewer = $request->user() instanceof User ? $request->user() : null;
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 120);
        $type = in_array($request->query('type'), Search::TYPES, true) ? (string) $request->query('type') : 'all';
        $sort = $request->query('sort') === 'new' ? 'new' : 'best';
        $exact = $request->query('exact') === '1';
        $all = $search->hasEngine();
        $forPosts = in_array($type, ['all', 'discussions', 'posts'], true);
        $visible = $forPosts && $q !== '' ? $tags->visible($viewer) : collect();
        $filters = $forPosts && $q !== '' ? Filters::from($request, $visible, $all) : new Filters;

        $page = max(1, (int) $request->query('page', 1));
        // The knowledge base answers first, once: on the first page of everything. One more than it shows says there's more.
        $posts = $forPosts ? $search->posts($q, $viewer, $type, $sort, $page, $filters, $exact, $type === 'all' && $page === 1 && $filters->count() === 0 ? self::ARTICLES + 1 : 0) : null;
        $articles = $kb->inOrder($search->articles, 'words');
        $asked = $search->corrected ?? $q; // people and groups by the word it was put right to
        $terms = Search::terms($asked);
        // A filter is about posts, so with one on, "All" is posts only.
        $people = in_array($type, $filters->count() > 0 ? ['people'] : ['all', 'people'], true) ? $search->people($asked, $viewer) : collect();
        $groups = in_array($type, $filters->count() > 0 ? ['groups'] : ['all', 'groups'], true) ? $search->groups($asked, $viewer) : collect();

        return view('forumwright::search.index', [
            'q' => $q, 'type' => $type, 'sort' => $sort, 'terms' => $terms, 'viewer' => $viewer, 'exact' => $exact, 'corrected' => $search->corrected,
            'posts' => $posts,
            'articles' => $articles->take(self::ARTICLES), 'articlesMore' => $articles->count() > self::ARTICLES, 'sections' => $articles->isEmpty() ? collect() : $kb->sections(),
            'more' => $search->more,
            'snippets' => $posts === null ? [] : $search->snippetTexts($posts->getCollection(), $terms, $viewer),
            'people' => $type === 'all' ? $people->take(4) : $people,
            'groups' => $type === 'all' ? $groups->take(4) : $groups,
            'peopleMore' => $type === 'all' && $people->count() > 4,
            'groupsMore' => $type === 'all' && $groups->count() > 4,
            'filters' => $filters, 'canFilter' => $forPosts && $posts !== null, 'allFilters' => $all,
            // The ones picked, then the busiest.
            'tags' => $visible->sortBy(fn ($t) => [in_array($t->id, $filters->tags, true) ? 0 : 1, -$t->discussions_count])->values(),
            'groupChoices' => $all && $posts !== null ? $search->groupChoices($viewer, $filters->group) : collect(),
        ]);
    }
}
