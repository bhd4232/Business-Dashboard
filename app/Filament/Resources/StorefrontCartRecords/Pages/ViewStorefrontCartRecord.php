<?php

namespace App\Filament\Resources\StorefrontCartRecords\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\StorefrontCartRecords\StorefrontCartRecordResource;
use App\Models\StorefrontCartRecord;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ViewStorefrontCartRecord extends ViewRecord
{
    protected static string $resource = StorefrontCartRecordResource::class;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.storefront.cart-view'),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewOrder')
                ->label(__('View order'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->visible(fn (StorefrontCartRecord $record): bool => $record->recovered_order_id !== null)
                ->url(fn (StorefrontCartRecord $record): string => OrderResource::getUrl('view', ['record' => $record->recovered_order_id])),
        ];
    }
}
