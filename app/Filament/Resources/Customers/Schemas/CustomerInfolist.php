<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Filament\Resources\Customers\Widgets\CustomerPurchaseSummaryWidget;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * The customer page (owner request 2026-11-06, redesign): an identity header, the four money cards, then the
 * contact / balance / risk cards. The order history below them is the OrdersRelationManager. The drawing lives in
 * resources/views/filament/customers/*.blade.php and the figures in Support\CustomerViewData.
 */
class CustomerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.customers.view-head')->columnSpanFull(),
                Livewire::make(CustomerPurchaseSummaryWidget::class, fn (Model $record): array => ['record' => $record])->columnSpanFull(),
                View::make('filament.customers.view-cards')->columnSpanFull(),
            ]);
    }
}
