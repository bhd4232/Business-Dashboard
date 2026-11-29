<?php

namespace App\Filament\Resources\StorefrontPaymentMethods\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StorefrontPaymentMethods\StorefrontPaymentMethodResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontPaymentMethod extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontPaymentMethodResource::class;

    public function getTitle(): string
    {
        return __('New payment method');
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
