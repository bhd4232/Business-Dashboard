<?php

namespace App\Filament\Resources\Vouchers\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class VoucherInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.vouchers.view-head')->columnSpanFull(),
                View::make('filament.vouchers.view-facts')->columnSpanFull(),
                View::make('filament.vouchers.view-details')->columnSpanFull(),
                View::make('filament.vouchers.view-notes')->columnSpanFull(),
                View::make('filament.vouchers.view-attachments')->columnSpanFull(),
            ]);
    }
}
