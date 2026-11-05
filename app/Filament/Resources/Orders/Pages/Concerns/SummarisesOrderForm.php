<?php

namespace App\Filament\Resources\Orders\Pages\Concerns;

use App\Filament\Resources\Orders\Support\OrderFormData;
use Filament\Schemas\Components\Component;

/**
 * Lets the views of the new-order and edit-order pages read what the form holds right now (see {@see OrderFormData}),
 * and gives both pages the same phone footer: the Save / Cancel row sticks to the bottom of the screen above the app's
 * bottom bar, while a wide screen keeps Save in the page header (CSS `.zz-pe-*` in theme.css).
 */
trait SummarisesOrderForm
{
    /**
     * What the page draws about the form so far.
     *
     * @return array<string, mixed>
     */
    public function formSummary(): array
    {
        return OrderFormData::summary($this->data ?? []);
    }

    public function getFormActionsContentComponent(): Component
    {
        return parent::getFormActionsContentComponent()->extraAttributes(['class' => 'zz-pe-footer']);
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-pe-page'];
    }
}
