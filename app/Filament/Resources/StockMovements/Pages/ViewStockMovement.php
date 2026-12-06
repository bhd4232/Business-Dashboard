<?php

namespace App\Filament\Resources\StockMovements\Pages;

use App\Filament\Resources\StockMovements\StockMovementResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewStockMovement extends ViewRecord
{
    protected static string $resource = StockMovementResource::class;

    public function getTitle(): string
    {
        return __('Stock movement').' #'.$this->getRecord()->getKey();
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-stock-movement-page'];
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->button()
                ->color('primary'),
        ];
    }
}
