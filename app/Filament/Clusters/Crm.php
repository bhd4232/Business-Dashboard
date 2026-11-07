<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class Crm extends NavigationCluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'CRM';

    protected static ?string $clusterBreadcrumb = 'CRM';

    protected static ?int $navigationSort = 1;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function canAccess(): bool
    {
        return static::canAccessClusteredComponents();
    }

    /** The only submenu is Emails (App\Filament\Concerns\InEmailsMenu). */
    protected static function submenuIcon(string $label): string|BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedEnvelopeOpen;
    }
}
