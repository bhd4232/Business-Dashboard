<?php

namespace App\Filament\Resources\CustomerPayments\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class CustomerPaymentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.customer-payments.view-head')->columnSpanFull(),
            View::make('filament.customer-payments.view-facts')->columnSpanFull(),
            View::make('filament.customer-payments.view-details')->columnSpanFull(),
        ]);
    }
}
