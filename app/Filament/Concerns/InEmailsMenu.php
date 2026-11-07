<?php

namespace App\Filament\Concerns;

/**
 * Marks a CRM page as one of the email pages, so the sidebar shows it under CRM → Emails (owner request 2026-11-04).
 * `NavigationCluster` reads `clusterSubmenu()`; a page without it stays a plain item of the cluster. The order inside
 * the submenu is each page's own `$navigationSort` (Email inbox 1, Email inbox settings 2, Email delivery 3, Email
 * Templates 4, Amazon SES 5). Integrations is not an email page and stays in Settings.
 */
trait InEmailsMenu
{
    public static function clusterSubmenu(): ?string
    {
        return __('Emails');
    }
}
