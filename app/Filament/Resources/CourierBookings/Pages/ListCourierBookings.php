<?php

namespace App\Filament\Resources\CourierBookings\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CourierBookings\CourierBookingResource;
use App\Models\CourierBooking;
use App\Support\BanglaDigits;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListCourierBookings extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CourierBookingResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            View::make('filament.courier-bookings.list-kpis'),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = CourierBooking::query();
        $problem = [
            CourierBooking::STATUS_RETURNED,
            CourierBooking::STATUS_FAILED,
            CourierBooking::STATUS_CANCELLED,
        ];

        return [
            'all' => Tab::make(__('All'))->badge(BanglaDigits::numberFormat((clone $all)->count())),
            'active' => Tab::make(__('Active'))
                ->badge(BanglaDigits::numberFormat((clone $all)->whereIn('status', CourierBooking::ACTIVE_STATUSES)->count()))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', CourierBooking::ACTIVE_STATUSES)),
            'delivered' => Tab::make(__('Delivered'))
                ->badge(BanglaDigits::numberFormat((clone $all)->whereIn('status', [CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_PARTIAL_DELIVERED])->count()))
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', [CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_PARTIAL_DELIVERED])),
            'problem' => Tab::make(__('Problem'))
                ->badge(BanglaDigits::numberFormat((clone $all)->whereIn('status', $problem)->count()))
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', $problem)),
        ];
    }
}
