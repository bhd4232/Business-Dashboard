<?php

namespace App\Filament\Resources\StockMovements\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StockMovements\StockMovementResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStockMovement extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StockMovementResource::class;

    public function getTitle(): string
    {
        return __('Add stock movement');
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
