<?php

namespace Forumwright\Admin;

use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;
use Filament\Navigation\NavigationManager;

/** The admin's search finds its places too, extensions' as well: those aren't in the side menu. */
final class Search extends DefaultGlobalSearchProvider
{
    public function getResults(string $query): GlobalSearchResults
    {
        $words = preg_split('/\s+/u', trim($query), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $places = array_filter(app(NavigationManager::class)->places(), fn (array $p): bool => array_filter($words, fn (string $w): bool => mb_stripos($p['words'], $w) === false) === []);
        // "badges" means the one called that, before a page that only has the word in it.
        usort($places, fn (array $a, array $b): int => (mb_stripos($a['words'], $words[0] ?? '') <=> mb_stripos($b['words'], $words[0] ?? '')) ?: strnatcasecmp($a['label'], $b['label']));
        $found = GlobalSearchResults::make();
        if ($places !== []) {
            $found->category('Admin', array_map(fn (array $p): GlobalSearchResult => new GlobalSearchResult($p['label'], $p['url'], $p['of'] === null ? [] : ['Extension' => $p['of']]), $places));
        }
        foreach (parent::getResults($query)?->getCategories() ?? [] as $name => $results) {
            $found->category((string) $name, $results);
        }

        return $found;
    }
}
