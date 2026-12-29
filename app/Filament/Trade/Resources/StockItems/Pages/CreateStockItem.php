<?php

namespace App\Filament\Trade\Resources\StockItems\Pages;

use App\Filament\Trade\Resources\StockItems\StockItemResource;
use App\Filament\Trade\TradeErrors;
use App\Models\Product;
use App\Services\TradeStockService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStockItem extends CreateRecord
{
    protected static string $resource = StockItemResource::class;

    public function getTitle(): string
    {
        return __('New item');
    }

    protected static bool $canCreateAnother = false;

    /** The item, then its opening stock as an "opening" movement in the stock ledger. */
    protected function handleRecordCreation(array $data): Model
    {
        $product = null;

        if (! TradeErrors::attempt(function () use ($data, &$product): void {
            $product = $this->createItem($data, (int) ($this->data['opening_stock'] ?? 0));
        })) {
            $this->halt();
        }

        return $product;
    }

    /** @param  array<string, mixed>  $data */
    protected function createItem(array $data, int $opening): Product
    {
        return app(TradeStockService::class)->createItem($data, $opening);
    }

    protected function getRedirectUrl(): string
    {
        return StockItemResource::getUrl('index');
    }
}
