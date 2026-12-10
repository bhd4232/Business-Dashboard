<?php

namespace App\Filament\Resources\PayoutBatches\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class PayoutBatchInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.payout-batches.view-head')->columnSpanFull(),
            View::make('filament.payout-batches.view-facts')->columnSpanFull(),
            View::make('filament.payout-batches.view-details')->columnSpanFull(),
        ]);
    }
}
