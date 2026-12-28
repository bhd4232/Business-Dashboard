<?php

namespace App\Filament\Resources\CourierBookings\Support;

use App\Models\CourierBooking;
use App\Support\BanglaDigits;
use App\Support\ModuleGuard;
use App\Support\MoneyFormatter;

class CourierBookingListData
{
    /**
     * @return array<int, array{label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        return ModuleGuard::run('admin.courier-bookings.kpi', function (): array {
            $active = CourierBooking::query()
                ->whereIn('status', CourierBooking::ACTIVE_STATUSES)
                ->count();

            $delivered = CourierBooking::query()
                ->whereIn('status', [CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_PARTIAL_DELIVERED])
                ->whereBetween('delivered_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count();

            $problem = CourierBooking::query()
                ->whereIn('status', [CourierBooking::STATUS_FAILED, CourierBooking::STATUS_RETURNED])
                ->count();

            $cod = (float) CourierBooking::query()
                ->whereIn('status', CourierBooking::ACTIVE_STATUSES)
                ->sum('cod_amount');

            return [
                ['label' => __('In transit'), 'value' => BanglaDigits::numberFormat($active), 'note' => __('Active bookings'), 'tone' => $active > 0 ? 'warn' : 'plain'],
                ['label' => __('Delivered this month'), 'value' => BanglaDigits::numberFormat($delivered), 'note' => __('This month'), 'tone' => $delivered > 0 ? 'ok' : 'plain'],
                ['label' => __('Failed / returned'), 'value' => BanglaDigits::numberFormat($problem), 'note' => __('Needs attention'), 'tone' => $problem > 0 ? 'bad' : 'plain'],
                ['label' => __('COD due'), 'value' => MoneyFormatter::screenCurrency($cod), 'note' => __('In transit'), 'tone' => 'plain'],
            ];
        }, []);
    }
}
