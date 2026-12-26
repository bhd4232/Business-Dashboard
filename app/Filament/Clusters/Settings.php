<?php

namespace App\Filament\Clusters;

use App\Support\Menu\AdminMenu;
use BackedEnum;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The Settings page: every settings screen on one page, in cards (the tabs of the menu's Settings section, see
 * App\Support\Menu\AdminMenu). The screens of this cluster and the settings screens of the other ones are both there.
 */
class Settings extends NavigationCluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 13;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    protected string $view = 'filament.clusters.settings';

    public static function canAccess(): bool
    {
        return static::canAccessClusteredComponents();
    }

    /** A page of its own, not a redirect to the first screen. */
    public function mount(): void {}

    public function getSubNavigation(): array
    {
        return [];
    }

    public function getTitle(): string|Htmlable
    {
        return __('Settings');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('Settings');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $cards = [];

        foreach (AdminMenu::section('settings')?->tabs ?? [] as $tab) {
            $items = AdminMenu::tabItems($tab);

            if ($items !== []) {
                $cards[] = ['label' => __($tab->label), 'icon' => $tab->icon, 'items' => $items];
            }
        }

        return ['cards' => $cards];
    }
}
