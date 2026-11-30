<?php

namespace App\Filament\Resources\CourierReturns;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CourierReturns\Pages\ListCourierReturns;
use App\Models\CourierReturn;
use App\Support\Lang;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class CourierReturnResource extends Resource
{
    protected static ?string $model = CourierReturn::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Returns';

    protected static ?int $navigationSort = 4;

    protected static bool $shouldRegisterNavigation = false;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['booking.order', 'provider']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('booking.tracking_id')
                    ->label(__('Tracking ID'))
                    ->icon(Heroicon::OutlinedTruck)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->searchable(['booking.tracking_id', 'booking.order.order_number', 'provider_reference'])
                    ->copyable()
                    ->description(fn (CourierReturn $record): string => $record->booking?->order?->order_number
                        ? __('Invoice').' '.$record->booking->order->order_number
                        : __('No invoice')),
                TextColumn::make('provider.name')
                    ->label(__('Provider'))
                    ->placeholder('—')
                    ->description(fn (CourierReturn $record): string => $record->provider_reference ?: __('No return reference')),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(CourierReturn::STATUSES)[$state ?? ''] ?? str($state)->headline()->toString()))
                    ->color(fn (?string $state): string => match ($state) {
                        CourierReturn::STATUS_COMPLETED => 'success',
                        CourierReturn::STATUS_APPROVED => 'info',
                        CourierReturn::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('reason')
                    ->limit(40)
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('requested_at')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->description(fn (CourierReturn $record): ?string => $record->resolved_at
                        ? __('Resolved').' '.$record->resolved_at->localFormat('d M Y, H:i')
                        : null),
                ViewColumn::make('phone_card')
                    ->view('filament.courier.returns-card')
                    ->label('')
                    ->hiddenFrom('lg')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(Lang::map(CourierReturn::STATUSES)),
            ]);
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
