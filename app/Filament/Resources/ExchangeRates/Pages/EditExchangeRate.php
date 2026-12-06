<?php

namespace App\Filament\Resources\ExchangeRates\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\ExchangeRates\ExchangeRateResource;
use Filament\Resources\Pages\EditRecord;

class EditExchangeRate extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = ExchangeRateResource::class;

    public function getTitle(): string
    {
        return __('Edit exchange rate');
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
