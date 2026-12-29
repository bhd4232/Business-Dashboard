<?php

namespace App\Filament\Clusters;

use App\Support\MailApp;
use App\Support\Menu\AdminMenu;
use Filament\Clusters\Cluster;
use Filament\Facades\Filament;

/**
 * A module's home for its addresses (`/admin/<cluster>/…`) and permissions. The sidebar does not follow the clusters:
 * it is built from App\Support\Menu\AdminMenu, and the breadcrumbs name the menu section for that reason.
 */
abstract class NavigationCluster extends Cluster
{
    protected static bool $shouldRegisterSubNavigation = false;

    /**
     * @param  array<int|string, string>  $breadcrumbs
     * @return array<int|string, string>
     */
    public static function unshiftClusterBreadcrumbs(array $breadcrumbs): array
    {
        $location = Filament::getCurrentPanel()?->getId() === 'admin' && ! MailApp::isRequest()
            ? AdminMenu::locate(AdminMenu::currentComponent())
            : null;

        if ($location === null) {
            return parent::unshiftClusterBreadcrumbs($breadcrumbs);
        }

        [$section] = $location;
        $label = __($section->label);
        $url = AdminMenu::sectionUrl($section);

        // The section often leads to the list the next crumb already links to; then it is plain text.
        return $url === null || array_key_exists($url, $breadcrumbs)
            ? [$label, ...$breadcrumbs]
            : [$url => $label, ...$breadcrumbs];
    }
}
