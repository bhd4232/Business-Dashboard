<?php

namespace App\Filament\Search;

use App\Support\MailApp;
use App\Support\Menu\AdminMenu;
use App\Support\ModuleGuard;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;

/** The search box: menu pages first (the short menu hides their names), then Filament's records. */
class AdminSearchProvider extends DefaultGlobalSearchProvider
{
    public function getResults(string $query): ?GlobalSearchResults
    {
        $pages = ModuleGuard::run(
            'admin.search.pages',
            fn (): array => AdminMenu::searchPages($query)
                ->take(8)
                ->map(fn (array $page): GlobalSearchResult => new GlobalSearchResult(
                    title: $page['title'],
                    url: $page['url'],
                    details: [__('Page') => $page['details']],
                ))
                ->all(),
            [],
        );

        // ZamZam Mail opens the email pages only, so it finds no records.
        $records = MailApp::isRequest() ? GlobalSearchResults::make() : parent::getResults($query);

        if ($pages === []) {
            return $records;
        }

        $results = GlobalSearchResults::make()->category(__('Pages'), $pages);

        foreach ($records?->getCategories() ?? [] as $name => $items) {
            $results->category($name, $items);
        }

        return $results;
    }
}
