<?php

namespace App\Filament\Resources\Containers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Containers\ContainerResource;
use App\Models\Container;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListContainers extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ContainerResource::class;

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
        $base = Container::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $base)->count()),
            'planned' => Tab::make(__('Planned'))
                ->badge((clone $base)->where('status', 'planned')->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'planned')),
            'on_the_way' => Tab::make(__('On the way'))
                ->badge((clone $base)->whereIn('status', ['booked', 'in_transit', 'customs'])->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', ['booked', 'in_transit', 'customs'])),
            'arrived' => Tab::make(__('Arrived'))
                ->badge((clone $base)->whereIn('status', ['arrived', 'released'])->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', ['arrived', 'released'])),
            'cancelled' => Tab::make(__('Cancelled'))
                ->badge((clone $base)->where('status', 'cancelled')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'cancelled')),
        ];
    }
}
