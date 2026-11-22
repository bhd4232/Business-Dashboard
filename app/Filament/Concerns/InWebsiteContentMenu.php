<?php

namespace App\Filament\Concerns;

/**
 * Marks a Site screen as one of the website's content lists (Noor Solar move, step 5), so the sidebar shows it under
 * Site → Website content and the Site menu does not grow by one item for each list.
 * `NavigationCluster` reads `clusterSubmenu()`. The order inside the group is each screen's own `$navigationSort`
 * (Blog posts 10, Projects 11, Testimonials 12, FAQ 13, Statistics 14, Certificates 15, Partners 16).
 */
trait InWebsiteContentMenu
{
    public static function clusterSubmenu(): ?string
    {
        return __('Website Content');
    }
}
