<?php

namespace App\Filament\Resources\CustomerRiskEvents\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CustomerRiskEvents\CustomerRiskEventResource;
use App\Models\CustomerRiskEvent;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCustomerRiskEvents extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CustomerRiskEventResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = CustomerRiskEvent::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'reduced' => Tab::make(__('Score reduced'))
                ->badge((clone $all)->where('score_change', '<', 0)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('score_change', '<', 0)),
            'raised' => Tab::make(__('Score raised'))
                ->badge((clone $all)->where('score_change', '>', 0)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('score_change', '>', 0)),
            'neutral' => Tab::make(__('No score change'))
                ->badge((clone $all)->where(fn (Builder $query): Builder => $query->whereNull('score_change')->orWhere('score_change', 0))->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where(fn (Builder $inner): Builder => $inner->whereNull('score_change')->orWhere('score_change', 0))),
        ];
    }
}
