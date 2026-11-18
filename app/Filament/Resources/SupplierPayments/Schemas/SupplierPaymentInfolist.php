<?php

namespace App\Filament\Resources\SupplierPayments\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class SupplierPaymentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.supplier-payments.view-head')->columnSpanFull(),
            View::make('filament.supplier-payments.view-facts')->columnSpanFull(),
            View::make('filament.supplier-payments.view-details')->columnSpanFull(),
        ]);
    }
}
