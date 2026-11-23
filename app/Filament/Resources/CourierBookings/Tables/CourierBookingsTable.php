<?php

namespace App\Filament\Resources\CourierBookings\Tables;

use App\Filament\Resources\CourierBookings\CourierBookingResource;
use App\Models\CourierBooking;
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
                    ->searchable()
                    ->sortable()
                    ->description(fn (CourierBooking $record): string => trim(($record->booked_at?->format('d M Y') ?? '').' · '.($record->provider_reference ?: __('No consignment ID')))),

                TextColumn::make('order.order_number')
                    ->label(__('Invoice'))
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->description(fn (CourierBooking $record): string => $record->recipient_name ?: __('No recipient')),

                TextColumn::make('provider.name')
                    ->label(__('Provider'))
                    ->placeholder('—')
                    ->description(fn (CourierBooking $record): string => $record->recipient_phone ?: '—'),

                TextColumn::make('cod_amount')
                    ->label(__('Cod amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->description(fn (CourierBooking $record): string => __('Margin :amount', ['amount' => \App\Support\MoneyFormatter::currency((float) ($record->margin ?? 0), 'BDT')])),

                TextColumn::make('booked_at')
                    ->label(__('Booked at'))
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->visibleFrom('lg')
                    ->toggleable(),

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
                ViewAction::make()->button()->color('primary'),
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
