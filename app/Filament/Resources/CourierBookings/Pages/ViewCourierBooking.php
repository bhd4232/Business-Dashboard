<?php

namespace App\Filament\Resources\CourierBookings\Pages;

use App\Filament\Resources\CourierBookings\CourierBookingResource;
use App\Support\ListHeaderActions;
use Filament\Resources\Pages\ViewRecord;

class ViewCourierBooking extends ViewRecord
{
    protected static string $resource = CourierBookingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CourierBookingResource::statusAction(),
            ListHeaderActions::menu([
                CourierBookingResource::syncSteadfastAction(),
                CourierBookingResource::requestReturnAction(),
                CourierBookingResource::trackAction(),
                CourierBookingResource::labelAction(),
                CourierBookingResource::cancelAction(),
            ]),
        ];
    }
}
