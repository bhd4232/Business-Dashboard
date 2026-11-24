<?php

namespace App\Filament\Resources\CourierReturns\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CourierReturns\CourierReturnResource;
use App\Models\CourierReturn;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCourierReturns extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CourierReturnResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = CourierReturn::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'requested' => Tab::make(__('Requested'))
                ->badge((clone $all)->where('status', CourierReturn::STATUS_REQUESTED)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', CourierReturn::STATUS_REQUESTED)),
            'approved' => Tab::make(__('Approved'))
                ->badge((clone $all)->where('status', CourierReturn::STATUS_APPROVED)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', CourierReturn::STATUS_APPROVED)),
            'completed' => Tab::make(__('Completed'))
                ->badge((clone $all)->where('status', CourierReturn::STATUS_COMPLETED)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', CourierReturn::STATUS_COMPLETED)),
            'rejected' => Tab::make(__('Rejected'))
                ->badge((clone $all)->where('status', CourierReturn::STATUS_REJECTED)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', CourierReturn::STATUS_REJECTED)),
        ];
    }
}
