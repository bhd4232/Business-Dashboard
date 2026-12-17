<?php

namespace App\Filament\Trade\Resources\StockItems\Pages;

use App\Filament\Trade\Resources\StockItems\StockItemResource;
use App\Services\TradeStockService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditStockItem extends EditRecord
{
    protected static string $resource = StockItemResource::class;

    protected function getHeaderActions(): array
    {
        return [StockItemResource::correctStockAction()->record($this->getRecord())];
    }

    /** Saves the item's details through the same service as the app. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(TradeStockService::class)->updateItem($record, $data);
    }

    protected function getRedirectUrl(): string
    {
        return StockItemResource::getUrl('index');
    }
}
