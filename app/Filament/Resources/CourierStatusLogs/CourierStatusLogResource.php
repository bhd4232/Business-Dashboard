<?php

namespace App\Filament\Resources\CourierStatusLogs;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CourierBookings\CourierBookingResource;
use App\Filament\Resources\CourierStatusLogs\Pages\ListCourierStatusLogs;
use App\Models\CourierBooking;
use App\Models\CourierStatusLog;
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

class CourierStatusLogResource extends Resource
{
    protected static ?string $model = CourierStatusLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Status Logs';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('courier status log');
    }

    public static function getPluralModelLabel(): string
    {
        return __('courier status logs');
    }

    public static function table(Table $table): Table
    {
        $label = fn (?string $state): string => Lang::map(CourierBooking::STATUSES)[$state ?? ''] ?? str($state)->headline()->toString();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['booking.order', 'creator']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (CourierStatusLog $record): ?string => $record->booking
                ? CourierBookingResource::getUrl('view', ['record' => $record->booking])
                : null)
            ->columns([
                TextColumn::make('booking.tracking_id')
                    ->label(__('Tracking ID'))
                    ->description(fn (CourierStatusLog $record): ?string => $record->booking?->order?->order_number)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('booking', fn (Builder $booking): Builder => $booking
                        ->where(fn (Builder $either): Builder => $either
                            ->where('tracking_id', 'like', "%{$search}%")
                            ->orWhereHas('order', fn (Builder $order): Builder => $order->where('order_number', 'like', "%{$search}%"))))),
                TextColumn::make('to_status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing($label)
                    ->color(fn (?string $state): string => CourierBookingResource::statusColor($state))
                    ->description(fn (CourierStatusLog $record): string => $record->from_status
                        ? __('Before: :status', ['status' => $label($record->from_status)])
                        : __('New')),
                TextColumn::make('note')
                    ->formatStateUsing(fn (?string $state): ?string => SystemText::forScreen($state))
                    ->limit(80)->wrap()->placeholder('—'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->description(fn (CourierStatusLog $record): string => $record->creator?->name ?? __('System')),
                ViewColumn::make('phone_card')
                    ->view('filament.courier-logs.status-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([SelectFilter::make('to_status')->label(__('Status'))->options(Lang::map(CourierBooking::STATUSES))]);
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
        return ['index' => ListCourierStatusLogs::route('/')];
    }
}
