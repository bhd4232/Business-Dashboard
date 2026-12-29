<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BusinessOverview;
use App\Filament\Widgets\TopBusinessPerformers;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Home → All figures: every card of the business (each opens the records
 * behind it) and the best-selling products, customers and suppliers. The home
 * page itself shows only the four most used ones.
 */
class AllFigures extends Page
{
    protected static ?string $slug = 'all-figures';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    public static function canAccess(): bool
    {
        // Whoever sees the home page saw these cards there before.
        return auth()->check();
    }

    public static function getNavigationLabel(): string
    {
        return __('All figures');
    }

    public function getTitle(): string|Htmlable
    {
        return __('All figures');
    }

    protected function getHeaderWidgets(): array
    {
        return [BusinessOverview::class, TopBusinessPerformers::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
