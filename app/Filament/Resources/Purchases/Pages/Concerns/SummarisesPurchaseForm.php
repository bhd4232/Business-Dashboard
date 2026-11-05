<?php

namespace App\Filament\Resources\Purchases\Pages\Concerns;

use App\Filament\Resources\Purchases\Support\PurchaseWizardData;

/**
 * Lets the views of the create and edit purchase pages read what the form holds right now (see {@see PurchaseWizardData}).
 */
trait SummarisesPurchaseForm
{
    /**
     * What the page draws about the form so far.
     *
     * @return array<string, mixed>
     */
    public function formSummary(): array
    {
        return PurchaseWizardData::summary($this->data ?? []);
    }
}
