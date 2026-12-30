<?php

namespace App\Filament\Resources\CourierReturns;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CourierBookings\CourierBookingResource;
use App\Filament\Resources\CourierReturns\Pages\ListCourierReturns;
use App\Models\CourierReturn;
use App\Support\Lang;
use App\Support\SystemText;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CourierReturnResource extends Resource
{
    protected static ?string $model = CourierReturn::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Returns';

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('courier return');
    }

    public static function getPluralModelLabel(): string
    {
        return __('courier returns');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['booking.order', 'provider']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (CourierReturn $record): ?string => $record->booking
                ? CourierBookingResource::getUrl('view', ['record' => $record->booking])
                : null)
            ->columns([
                TextColumn::make('booking.tracking_id')
                    ->label(__('Tracking ID'))
                    ->description(fn (CourierReturn $record): ?string => $record->booking?->order?->order_number)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $either): Builder => $either
                        ->where('provider_reference', 'like', "%{$search}%")
                        ->orWhereHas('booking', fn (Builder $booking): Builder => $booking
                            ->where('tracking_id', 'like', "%{$search}%")
                            ->orWhereHas('order', fn (Builder $order): Builder => $order->where('order_number', 'like', "%{$search}%"))))),
                TextColumn::make('provider.name')
                    ->label(__('Courier'))
                    ->description(fn (CourierReturn $record): ?string => $record->provider_reference
                        ? __('Return Reference').': '.$record->provider_reference
                        : null),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Lang::map(CourierReturn::STATUSES)[$state ?? ''] ?? str($state)->headline()->toString())
                    ->color(fn (?string $state): string => self::statusColor($state)),
                TextColumn::make('reason')
                    ->formatStateUsing(fn (?string $state): ?string => SystemText::forScreen($state))
                    ->limit(80)
                    ->wrap()
                    ->placeholder('—'),
                TextColumn::make('requested_at')
                    ->dateTime()
                    ->placeholder('—')
                    ->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.courier-logs.return-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(Lang::map(CourierReturn::STATUSES)),
            ]);
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            CourierReturn::STATUS_RECEIVED, CourierReturn::STATUS_COMPLETED => 'success',
            CourierReturn::STATUS_EXPECTED, CourierReturn::STATUS_REQUESTED => 'warning',
            CourierReturn::STATUS_APPROVED => 'info',
            CourierReturn::STATUS_REJECTED => 'danger',
            default => 'gray',
        };
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->hasPermission('sales.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourierReturns::route('/'),
        ];
    }
}
