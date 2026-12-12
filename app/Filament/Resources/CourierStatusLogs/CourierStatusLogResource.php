<?php

namespace App\Filament\Resources\CourierStatusLogs;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CourierStatusLogs\Pages\ListCourierStatusLogs;
use App\Models\CourierBooking;
use App\Models\CourierStatusLog;
use App\Support\Lang;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class CourierStatusLogResource extends Resource
{
    protected static ?string $model = CourierStatusLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Status Logs';

    protected static ?int $navigationSort = 3;

    protected static bool $shouldRegisterNavigation = false;

    public static function table(Table $table): Table
    {
        $statusLabel = fn (?string $state): string => __(Lang::map(CourierBooking::STATUSES)[$state ?? ''] ?? str($state)->headline()->toString());
        $statusColor = fn (?string $state): string => match ($state) {
            CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_PARTIAL_DELIVERED => 'success',
            CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'danger',
            CourierBooking::STATUS_BOOKING_PENDING, CourierBooking::STATUS_BOOKED, CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT => 'warning',
            default => 'gray',
        };

        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('summary')
                ->label(__('Courier status'))
                ->state(fn (CourierStatusLog $record): string => self::summaryHtml($record))
                ->html()
                ->visibleFrom('md')
                ->hiddenFrom('xl'),
            TextColumn::make('booking.tracking_id')
                ->label(__('Tracking ID'))
                ->searchable(['booking.tracking_id', 'booking.order.order_number'])
                ->icon(Heroicon::OutlinedSignal)
                ->extraCellAttributes(['class' => 'zz-identity-cell'])
                ->copyable()
                ->description(fn (CourierStatusLog $record): string => $record->booking?->order?->order_number
                    ? __('Invoice').' '.$record->booking->order->order_number
                    : __('No invoice'))
                ->visibleFrom('xl'),
            TextColumn::make('from_status')
                ->label(__('From'))
                ->placeholder(__('New'))
                ->badge()
                ->formatStateUsing($statusLabel)
                ->color($statusColor)
                ->visibleFrom('xl'),
            TextColumn::make('to_status')
                ->label(__('To'))
                ->badge()
                ->formatStateUsing($statusLabel)
                ->color($statusColor)
                ->visibleFrom('xl'),
            TextColumn::make('note')
                ->limit(40)
                ->tooltip(fn (CourierStatusLog $record): ?string => $record->note)
                ->placeholder('—')
                ->toggleable()
                ->visibleFrom('xl'),
            TextColumn::make('creator.name')
                ->label(__('Changed by'))
                ->placeholder(__('System'))
                ->description(fn (CourierStatusLog $record): string => $record->created_at?->localFormat('d M Y, H:i') ?: '')
                ->visibleFrom('xl'),
            ViewColumn::make('phone_card')
                ->view('filament.courier.status-log-card')
                ->label('')
                ->hiddenFrom('md')
                ->extraAttributes(['class' => 'zz-cl-card-cell']),
        ])->filters([SelectFilter::make('to_status')->options(Lang::map(CourierBooking::STATUSES))]);
    }

    /** The narrow layout between the phone card and the full 1280px table. */
    public static function summaryHtml(CourierStatusLog $record): string
    {
        $label = fn (?string $status): string => $status
            ? __(Lang::map(CourierBooking::STATUSES)[$status] ?? str($status)->headline()->toString())
            : __('New');

        return '<div class="space-y-1" style="min-width: 16rem">'
            .'<div class="text-xs text-gray-500 dark:text-gray-400">'.e(collect([
                $record->booking?->order?->order_number ?: __('No invoice'),
                $record->created_at?->localFormat('d M, H:i'),
                $record->creator?->name ?: __('System'),
            ])->filter()->implode(' · ')).'</div>'
            .'<div class="font-semibold">'.e($record->booking?->tracking_id ?: __('No tracking ID')).'</div>'
            .'<div class="text-sm whitespace-normal break-words">'.e($label($record->from_status).' → '.$label($record->to_status)).'</div>'
            .(filled($record->note) ? '<div class="text-sm whitespace-normal break-words">'.e($record->note).'</div>' : '')
            .'</div>';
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
