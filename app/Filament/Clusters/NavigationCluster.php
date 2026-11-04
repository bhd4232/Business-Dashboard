<?php

namespace App\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Navigation\NavigationItem;
use Filament\Support\Enums\IconSize;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\View\ComponentAttributeBag;

use function Filament\Support\generate_icon_html;

abstract class NavigationCluster extends Cluster
{
    protected static bool $shouldRegisterSubNavigation = false;

    /**
     * Show clustered resources as icon-bearing links inside their module submenu.
     *
     * A page that declares `clusterSubmenu()` (see App\Filament\Concerns\InEmailsMenu) is not listed on its own: it goes
     * under one collapsible row of that name (CRM → Emails), right after the row and in the pages' own sort order.
     *
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $parentItems = parent::getNavigationItems();
        $parentItem = $parentItems[0] ?? null;

        if (! $parentItem) {
            return [];
        }

        /** @var list<array{sort: int, items: list<NavigationItem>}> $entries */
        $entries = [];
        /** @var array<string, list<NavigationItem>> $submenus */
        $submenus = [];

        foreach (static::getClusteredComponents() as $component) {
            if (! $component::shouldRegisterNavigation() || ! $component::canAccess()) {
                continue;
            }

            $submenu = method_exists($component, 'clusterSubmenu') ? $component::clusterSubmenu() : null;

            foreach ($component::getNavigationItems() as $childItem) {
                $iconAttributes = static::iconAttributes($childItem->getIcon());

                if ($iconAttributes !== []) {
                    $childItem->extraAttributes([
                        'class' => 'zz-sidebar-child-item',
                        ...$iconAttributes,
                    ], merge: true);
                }

                $childItem->group(null)->parentItem(null);

                if (filled($submenu)) {
                    $submenus[$submenu][] = $childItem;

                    continue;
                }

                $entries[] = ['sort' => $childItem->getSort(), 'items' => [$childItem]];
            }
        }

        foreach ($submenus as $label => $members) {
            $entries[] = static::submenuEntry($label, $members);
        }

        $childItems = collect($entries)
            ->sortBy(fn (array $entry): int => $entry['sort'])
            ->flatMap(fn (array $entry): array => $entry['items'])
            ->values()
            ->all();

        $isActive = request()->routeIs(static::getNavigationItemActiveRoutePattern());

        return [
            $parentItem
                ->url(null)
                ->childItems($childItems)
                ->extraAttributes([
                    'class' => 'zz-sidebar-menu-parent'.($isActive ? ' zz-sidebar-route-active' : ''),
                    'data-zz-sidebar-menu' => static::getNavigationLabel(),
                ]),
        ];
    }

    /**
     * The icon of a submenu row. Null takes the icon of the submenu's first page.
     */
    protected static function submenuIcon(string $label): string|BackedEnum|Htmlable|null
    {
        return null;
    }

    /**
     * One collapsible row plus its pages. The sidebar draws two levels, so the pages are siblings of the row, indented
     * and shown or hidden together with it by the sidebar script (`data-zz-submenu`). The row starts open when one of
     * its pages is the current page, and carries the sum of the pages' numeric badges (the unread mail count).
     *
     * @param  list<NavigationItem>  $members
     * @return array{sort: int, items: list<NavigationItem>}
     */
    protected static function submenuEntry(string $label, array $members): array
    {
        usort($members, fn (NavigationItem $a, NavigationItem $b): int => $a->getSort() <=> $b->getSort());

        $key = substr(md5($label), 0, 8);
        $open = collect($members)->contains(fn (NavigationItem $member): bool => $member->isActive());
        $badge = collect($members)
            ->map(fn (NavigationItem $member): ?string => $member->getBadge())
            ->filter(fn (?string $value): bool => is_numeric($value))
            ->sum(fn (string $value): int => (int) $value);

        foreach ($members as $member) {
            $member->extraAttributes([
                'class' => 'zz-sidebar-grandchild-item'.($open ? ' zz-sidebar-grandchild-open' : ''),
                'data-zz-submenu' => $key,
            ], merge: true);
        }

        $icon = static::submenuIcon($label) ?? $members[0]->getIcon();

        $row = NavigationItem::make($label)
            ->icon($icon)
            ->sort($members[0]->getSort())
            ->url(null)
            ->badge($badge > 0 ? (string) $badge : null)
            ->extraAttributes([
                'class' => 'zz-sidebar-child-item zz-sidebar-submenu-toggle'.($open ? ' zz-sidebar-submenu-open' : ''),
                'data-zz-submenu' => $key,
                ...static::iconAttributes($icon),
            ]);

        return ['sort' => $members[0]->getSort(), 'items' => [$row, ...$members]];
    }

    /**
     * The attributes the sidebar script uses to put an item's icon in front of its label.
     *
     * @return array<string, string>
     */
    protected static function iconAttributes(string|BackedEnum|Htmlable|null $icon): array
    {
        $iconHtml = generate_icon_html(
            $icon,
            attributes: (new ComponentAttributeBag)->class([
                'fi-sidebar-item-icon',
                'zz-sidebar-child-icon',
            ]),
            size: IconSize::Large,
        )?->toHtml();

        return filled($iconHtml) ? ['data-zz-sidebar-icon' => base64_encode($iconHtml)] : [];
    }
}
