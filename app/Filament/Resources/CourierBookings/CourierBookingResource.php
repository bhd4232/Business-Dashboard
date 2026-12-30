<?php

namespace App\Filament\Resources\CourierBookings;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CourierBookings\Pages\ListCourierBookings;
use App\Filament\Resources\CourierBookings\Pages\ViewCourierBooking;
use App\Filament\Resources\Orders\Actions\CourierBookingFeedback;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Services\CourierManager;
use App\Services\CourierService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Validation\ValidationException;
use App\Support\Lang;
use App\Support\SystemText;

class CourierBookingResource extends Resource
{
    protected static ?string $model = CourierBooking::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Bookings';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'tracking_id';

    public static function getModelLabel(): string
    {
        return __('courier booking');
    }

    public static function getPluralModelLabel(): string
    {
        return __('courier bookings');
    }

    public static function table(Table $table): Table
    {
        return \App\Filament\Resources\CourierBookings\Tables\CourierBookingsTable::configure($table);

    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.courier-bookings.view-head')->columnSpanFull(),

            Section::make(__('Booking'))
                ->icon('heroicon-o-clipboard-document-check')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('recipient_name'),
                    TextEntry::make('recipient_phone')
                        ->url(fn (CourierBooking $record): ?string => $record->recipient_phone ? 'tel:'.$record->recipient_phone : null),
                    TextEntry::make('recipient_address'),
                    TextEntry::make('order.order_number')
                        ->label(__('Invoice'))
                        ->placeholder(__('No invoice'))
                        ->color('primary')
                        ->url(fn (CourierBooking $record): ?string => $record->order && OrderResource::canView($record->order)
                            ? OrderResource::getUrl('view', ['record' => $record->order])
                            : null),
                    TextEntry::make('provider_reference')
                        ->label(__('Consignment ID'))
                        ->visible(fn (CourierBooking $record): bool => filled($record->provider_reference)),
                ])
                ->columns(2),

            Section::make(__('Delivery Economics'))
                ->icon('heroicon-o-calculator')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('delivery_fee_charged')->label(__('Delivery Fee'))->moneyWithoutTrailingZeroes('BDT')->placeholder(__('Not configured')),
                    TextEntry::make('delivery_cost')->label(__('Courier Cost'))->moneyWithoutTrailingZeroes('BDT')->placeholder(__('Not configured')),
                    TextEntry::make('cod_charge_amount')->label(__('COD Charge'))->moneyWithoutTrailingZeroes('BDT')->placeholder(__('Not configured')),
                    TextEntry::make('margin')
                        ->moneyWithoutTrailingZeroes('BDT')
                        ->placeholder(__('Not configured'))
                        ->color(fn (?string $state): ?string => $state === null ? null : ((float) $state >= 0 ? 'success' : 'danger')),
                ])
                ->columns(4)
                ->collapsible()
                // Nothing to read until the courier's prices are set up.
                ->collapsed(fn (CourierBooking $record): bool => $record->delivery_fee_charged === null && $record->delivery_cost === null
                    && $record->cod_charge_amount === null && $record->margin === null),

            Section::make(__('Status Logs'))
                ->icon('heroicon-o-arrow-path')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-booking-logs'])
                ->columnSpanFull()
                ->visible(fn (CourierBooking $record): bool => $record->statusLogs()->exists())
                ->schema([
                    RepeatableEntry::make('statusLogs')
                        ->hiddenLabel()
                        ->schema([
                            TextEntry::make('created_at')->dateTime(),
                            TextEntry::make('from_status')
                                ->placeholder(__('New'))
                                ->formatStateUsing(fn (?string $state): string => Lang::map(CourierBooking::STATUSES)[$state ?? ''] ?? str($state)->headline()->toString()),
                            TextEntry::make('to_status')
                                ->badge()
                                ->formatStateUsing(fn (?string $state): string => Lang::map(CourierBooking::STATUSES)[$state ?? ''] ?? str($state)->headline()->toString()),
                            TextEntry::make('note')->formatStateUsing(fn (?string $state): ?string => SystemText::forScreen($state))->placeholder('-'),
                        ])
                        ->columns(4)
                        ->contained(false),
                ]),
        ]);
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('courier_bookings') && (Auth::user()?->hasPermission('sales.view') ?? false);
    }

    public static function canView(Model $record): bool
    {
        return SchemaFacade::hasTable('courier_bookings') && (Auth::user()?->hasPermission('sales.view') ?? false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourierBookings::route('/'),
            'view' => ViewCourierBooking::route('/{record}'),
        ];
    }

    public static function statusAction(): Action
    {
        return Action::make('updateStatus')
            ->label(__('Update status'))
            ->icon('heroicon-o-arrow-path')
            ->schema([
                Select::make('status')
                    ->options(Lang::map(CourierBooking::STATUSES))
                    ->required()
                    ->native(false),
                Textarea::make('note')
                    ->rows(3),
            ])
            ->action(function (Action $action, CourierBooking $record, array $data): void {
                CourierBookingFeedback::run($action, fn () => app(CourierService::class)->updateStatus($record, $data['status'], $data['note'] ?? null), __('Courier status updated'));
            });
    }

    public static function syncSteadfastAction(): Action
    {
        return Action::make('syncSteadfast')
            ->label(__('Sync courier status'))
            ->icon('heroicon-o-arrow-path')
            ->visible(fn (CourierBooking $record): bool => in_array($record->provider?->driver, CourierProvider::API_DRIVERS, true))
            ->action(function (Action $action, CourierBooking $record): void {
                CourierBookingFeedback::run($action, fn () => app(CourierManager::class)->sync($record), __('Courier status synced'));
            });
    }

    public static function requestReturnAction(): Action
    {
        return Action::make('requestReturn')
            ->label(__('Request return'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('warning')
            ->schema([
                Textarea::make('reason')
                    ->rows(3)
                    ->infoTip(__('Optional — why this parcel is being returned.')),
            ])
            ->visible(fn (CourierBooking $record): bool => $record->provider?->driver === CourierProvider::DRIVER_STEADFAST
                && ! in_array($record->status, [CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED], true))
            ->action(function (CourierBooking $record, array $data): void {
                try {
                    app(CourierService::class)->requestReturn($record, $data);

                    Notification::make()
                        ->title(__('Return requested'))
                        ->success()
                        ->send();
                } catch (\Throwable $exception) {
                    Notification::make()
                        ->title(__('Return request failed'))
                        ->body($exception instanceof ValidationException
                            ? collect($exception->errors())->flatten()->implode(' ')
                            : $exception->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancelBooking')
            ->label(__('Cancel booking'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            // No courier offers a cancel call here: this only marks the booking cancelled in the ERP.
            ->modalDescription(__('This marks the booking cancelled in this app only — it does not cancel the parcel at the courier. Cancel it in the courier\'s own panel too.'))
            ->visible(fn (CourierBooking $record): bool => ! in_array($record->status, [CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED], true))
            ->action(function (Action $action, CourierBooking $record): void {
                CourierBookingFeedback::run($action, fn () => app(CourierManager::class)->cancel($record), __('Booking marked cancelled'));
            });
    }

    public static function trackAction(): Action
    {
        return Action::make('track')
            ->icon('heroicon-o-map-pin')
            ->url(fn (CourierBooking $record): ?string => app(CourierManager::class)->adapter($record->provider)->trackingUrl($record))
            ->openUrlInNewTab()
            ->visible(fn (CourierBooking $record): bool => filled(app(CourierManager::class)->adapter($record->provider)->trackingUrl($record)));
    }

    public static function labelAction(): Action
    {
        return Action::make('printLabel')
            ->label(__('Print label'))
            ->icon('heroicon-o-printer')
            ->url(fn (CourierBooking $record): ?string => app(CourierManager::class)->adapter($record->provider)->labelUrl($record))
            ->openUrlInNewTab()
            ->visible(fn (CourierBooking $record): bool => filled(app(CourierManager::class)->adapter($record->provider)->labelUrl($record)));
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            CourierBooking::STATUS_DELIVERED => 'success',
            CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'danger',
            CourierBooking::STATUS_BOOKED, CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT => 'warning',
            default => 'gray',
        };
    }
}
