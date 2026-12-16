<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class Storefront extends NavigationCluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = 'Site';

    protected static ?string $clusterBreadcrumb = 'Site';

    protected static ?int $navigationSort = 12;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function canAccess(): bool
    {
        return static::canAccessClusteredComponents();
    }

    /** The only submenu is Website content (App\Filament\Concerns\InWebsiteContentMenu); its icon does not depend on which page is first. */
    protected static function submenuIcon(string $label): string|BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedRectangleStack;
    }
}
