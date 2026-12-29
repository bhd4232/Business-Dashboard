<?php

namespace App\Filament\Trade\Resources\GoodsIn\Pages;

use App\Filament\Trade\Resources\GoodsIn\GoodsInResource;
use App\Filament\Trade\TradeErrors;
use App\Models\Purchase;
use App\Services\TradeGoodsInService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateGoodsIn extends CreateRecord
{
    protected static string $resource = GoodsInResource::class;

    public function getTitle(): string
    {
        return __('New purchase');
    }

    protected static bool $canCreateAnother = false;

    /**
     * The purchase as a draft with its items, then received when the goods
     * are already here — the ERP's purchase rules move the stock either way.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $purchase = null;

        if (! TradeErrors::attempt(function () use ($data, &$purchase): void {
            $purchase = $this->createPurchase($data);
        })) {
            $this->halt();
        }

        return $purchase;
    }

    /** @param  array<string, mixed>  $data */
    protected function createPurchase(array $data): Purchase
    {
        // Saved by TradeGoodsInService, the same code as the app's Manager portal.
        return app(TradeGoodsInService::class)->create($data);
    }

    protected function getRedirectUrl(): string
    {
        return GoodsInResource::getUrl('index');
    }
}
