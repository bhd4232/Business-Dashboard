<?php

namespace App\Filament\Resources\CourierBookings\Tables;

use App\Filament\Resources\CourierBookings\CourierBookingResource;
use App\Models\CourierBooking;
use App\Support\MoneyFormatter;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class CourierBookingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['order.customer', 'provider']))
            ->defaultSort('booked_at', 'desc')
            ->columns([
                TextColumn::make('tracking_id')
                    ->label(__('Tracking id'))
                    ->searchable(['tracking_id', 'provider_reference'])
                    ->sortable()
                    ->description(fn (CourierBooking $record): string => implode(' · ', array_filter([
                        $record->booked_at?->localFormat('d M Y, h:i A'),
                        $record->provider_reference,
                    ]))),

                TextColumn::make('recipient_name')
                    ->label(__('Recipient'))
                    ->searchable(['recipient_name', 'recipient_phone'])
                    ->placeholder(__('No recipient'))
                    ->description(fn (CourierBooking $record): ?string => $record->recipient_phone),

                TextColumn::make('order.order_number')
                    ->label(__('Invoice'))
                    ->searchable()
                    ->sortable()
                    ->placeholder(__('No invoice'))
                    ->description(fn (CourierBooking $record): ?string => $record->provider?->name),

                TextColumn::make('cod_amount')
                    ->label(__('Cod amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->description(fn (CourierBooking $record): ?string => $record->margin === null ? null
                        : __('Margin :amount', ['amount' => MoneyFormatter::screenCurrency((float) $record->margin)])),

                // The date is under the tracking ID; its own column is there for whoever wants to sort by it.
                TextColumn::make('booked_at')
                    ->label(__('Booked at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => __(CourierBooking::STATUSES[$state ?? ''] ?? Str::headline((string) $state)))
                    ->color(fn (?string $state): string => match ($state) {
                        CourierBooking::STATUS_DELIVERED => 'success',
                        CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'danger',
                        CourierBooking::STATUS_BOOKED, CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT => 'warning',
                        default => 'gray',
                    }),
                ViewColumn::make('phone_card')
                    ->view('filament.courier-bookings.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(array_map(fn (string $label): string => __($label), CourierBooking::STATUSES))
                    ->multiple(),
                SelectFilter::make('courier_provider_id')
                    ->label(__('Provider'))
                    ->relationship('provider', 'name'),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('gray'),
                ActionGroup::make([
                    CourierBookingResource::statusAction(),
                    CourierBookingResource::syncSteadfastAction(),
                    CourierBookingResource::requestReturnAction(),
                    CourierBookingResource::trackAction(),
                    CourierBookingResource::labelAction(),
                    CourierBookingResource::cancelAction(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ]);
    }
}
