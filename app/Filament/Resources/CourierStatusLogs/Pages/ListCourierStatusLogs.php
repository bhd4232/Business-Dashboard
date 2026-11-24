<?php

namespace App\Filament\Resources\CourierStatusLogs\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CourierStatusLogs\CourierStatusLogResource;
use App\Models\CourierBooking;
use App\Models\CourierStatusLog;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCourierStatusLogs extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CourierStatusLogResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = CourierStatusLog::query();
        $delivered = [CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_PARTIAL_DELIVERED];
        $problem = [CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED];

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'active' => Tab::make(__('In transit'))
                ->badge((clone $all)->whereIn('to_status', CourierBooking::ACTIVE_STATUSES)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('to_status', CourierBooking::ACTIVE_STATUSES)),
            'delivered' => Tab::make(__('Delivered'))
                ->badge((clone $all)->whereIn('to_status', $delivered)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('to_status', $delivered)),
            'problem' => Tab::make(__('Problem'))
                ->badge((clone $all)->whereIn('to_status', $problem)->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('to_status', $problem)),
        ];
    }
}
