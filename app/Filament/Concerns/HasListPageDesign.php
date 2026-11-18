<?php

namespace App\Filament\Concerns;

/**
 * Opt a Filament list page into the shared ERP list-page layer.
 *
 * The layer is the Orders list design made reusable: page header, KPI strip,
 * tabs, toolbar, two-line rows and the phone card grid all key off
 * `.zz-list-page`. Orders is the visual reference; a page only opts in after
 * its table/cards have been checked.
 */
trait HasListPageDesign
{
    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page'];
    }
}
