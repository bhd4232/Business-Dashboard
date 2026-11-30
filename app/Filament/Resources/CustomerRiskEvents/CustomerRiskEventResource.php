<?php

namespace App\Filament\Resources\CustomerRiskEvents;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CustomerRiskEvents\Pages\ListCustomerRiskEvents;
use App\Models\CustomerRiskEvent;
use App\Support\ModuleGuard;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CustomerRiskEventResource extends Resource
{
    protected static ?string $model = CustomerRiskEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Risk Events';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'order']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('customer.name')
                    ->label(__('Customer'))
                    ->searchable()
                    ->icon(Heroicon::OutlinedUser)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->placeholder('—')
                    ->description(fn (CustomerRiskEvent $record): string => $record->created_at?->localFormat('d M Y, H:i') ?: ''),
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('event_type')
                    ->label(__('Event'))
                    ->badge()
                    ->searchable()
                    ->formatStateUsing(fn (string $state): string => __(str($state)->headline()->toString()))
                    ->color(fn (string $state): string => match (true) {
                        str_contains($state, 'return'), str_contains($state, 'cancel'), str_contains($state, 'fail') => 'danger',
                        str_contains($state, 'deliver'), str_contains($state, 'approved') => 'success',
                        str_contains($state, 'fraud'), str_contains($state, 'review') => 'warning',
                        default => 'info',
                    }),
                TextColumn::make('score_change')
                    ->label(__('Change'))
                    ->formatStateUsing(fn ($state): string => (int) $state > 0 ? '+'.(int) $state : (string) (int) $state)
                    ->color(fn ($state): string => (int) $state < 0 ? 'danger' : ((int) $state > 0 ? 'success' : 'gray'))
                    ->sortable(),
                TextColumn::make('metadata')
                    ->label(__('Metadata'))
                    ->formatStateUsing(fn ($state): string => is_array($state) ? json_encode($state) : (string) $state)
                    ->limit(50)
                    ->wrap()
                    ->toggleable(),
                ViewColumn::make('phone_card')
                    ->view('filament.courier.risk-event-card')
                    ->label('')
                    ->hiddenFrom('lg')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
            ])
            ->filters([
                SelectFilter::make('event_type')
                    ->label(__('Event'))
                    ->options(fn (): array => ModuleGuard::run(
                        'admin.customer-risk-events.event-types',
                        fn (): array => CustomerRiskEvent::query()
                            ->distinct()
                            ->orderBy('event_type')
                            ->pluck('event_type')
                            ->mapWithKeys(fn (string $type): array => [$type => __(str($type)->headline()->toString())])
                            ->all(),
                        [],
                    )),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Schema::hasTable('customer_risk_events') && (Auth::user()?->hasPermission('sales.view') ?? false);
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
        return ['index' => ListCustomerRiskEvents::route('/')];
    }
}
