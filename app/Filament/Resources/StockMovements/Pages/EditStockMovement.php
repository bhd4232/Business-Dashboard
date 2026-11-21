<?php

namespace App\Filament\Resources\StockMovements\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\StockMovements\StockMovementResource;
use Filament\Resources\Pages\EditRecord;

class EditStockMovement extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StockMovementResource::class;

    public function getTitle(): string
    {
        return __('Edit stock movement').' #'.$this->getRecord()->getKey();
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
