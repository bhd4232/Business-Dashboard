<?php

namespace App\Filament\Widgets;

use Illuminate\Support\Arr;

/**
 * The four figures of the home page: today's sales and collections, what
 * customers owe and what is in the accounts. Every other figure is on Home →
 * All figures (BusinessOverview, which this widget takes its cards and pop-ups
 * from, so the two can never disagree).
 */
class HomeSummary extends BusinessOverview
{
    protected static bool $isDiscovered = false;

    protected function getHeading(): ?string
    {
        return null;
    }

    /** @return array<string, int> */
    protected function getColumns(): array
    {
        return ['default' => 2, 'lg' => 4];
    }

    protected function getStats(): array
    {
        $stats = $this->stats();
        // What came in from customers reads better as "collected" next to the sales.
        $stats['customer_payments']->label(__('Collected today'));

        return array_values(Arr::only($stats, ['sales_today', 'customer_payments', 'customer_due', 'account_balance']));
    }
}
