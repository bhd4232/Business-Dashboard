<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class Ads extends NavigationCluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $navigationLabel = 'Ads';

    protected static ?int $navigationSort = 7;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected string $view = 'filament.clusters.ads';

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-ads-landing-page'];
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ads');
    }

    public static function getNavigationLabel(): string
    {
        return __('Ads');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('Ads');
    }

    /**
     * The cluster root is a real module launcher; the old base behaviour
     * redirected straight to the first child page (the dashboard), so this
     * route never had a landing screen of its own.
     */
    public function mount(): void {}

    public function getSubNavigation(): array
    {
        // The landing cards are the module navigation; the generated
        // cluster dropdown has no current item on this page.
        return [];
    }

    public static function canAccess(): bool
    {
        return static::canAccessClusteredComponents();
    }
}
