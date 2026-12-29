<?php

namespace App\Filament\Concerns;

/**
 * A redesigned list page: the shared list-page layer, and on a phone each row as one card (x-record-card). Use it only
 * where the table has a `phone_card` column: on a phone the other cells are hidden.
 */
trait HasCardListPage
{
    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-card-list-page'];
    }
}
