<?php

namespace App\Filament\Resources\Shipments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Shipment;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListShipments extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ShipmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $base = Shipment::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $base)->count()),
            'planned' => Tab::make(__('Planned'))
                ->badge((clone $base)->where('status', 'planned')->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'planned')),
            'on_the_way' => Tab::make(__('On the way'))
                ->badge((clone $base)->whereIn('status', ['booked', 'shipped', 'in_transit', 'customs'])->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', ['booked', 'shipped', 'in_transit', 'customs'])),
            'received' => Tab::make(__('Received'))
                ->badge((clone $base)->where('status', 'received')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'received')),
            'cancelled' => Tab::make(__('Cancelled'))
                ->badge((clone $base)->where('status', 'cancelled')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'cancelled')),
        ];
    }
}
