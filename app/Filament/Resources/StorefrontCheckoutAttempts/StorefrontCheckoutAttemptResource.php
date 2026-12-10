<?php

namespace App\Filament\Resources\StorefrontCheckoutAttempts;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\StorefrontCheckoutAttempts\Pages\ListStorefrontCheckoutAttempts;
use App\Models\StorefrontCheckoutAttempt;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class StorefrontCheckoutAttemptResource extends Resource
{
    protected static ?string $model = StorefrontCheckoutAttempt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $cluster = Storefront::class;

    protected static ?string $navigationLabel = 'Checkout Attempts';

    protected static ?int $navigationSort = 8;

    public static function getModelLabel(): string
    {
        return __('Checkout Attempt');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Checkout Attempts');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('phone_mask')
                    ->label(__('Phone'))
                    ->icon(Heroicon::OutlinedDevicePhoneMobile)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->placeholder('-')
                    ->description(fn (StorefrontCheckoutAttempt $record): string => collect([
                        $record->created_at?->localFormat('d M Y, H:i'),
                        $record->ip_mask ? __('IP').' '.$record->ip_mask : null,
                    ])->filter()->implode(' · '))
                    ->searchable(),
                TextColumn::make('outcome')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => static::outcomeLabels()[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        StorefrontCheckoutAttempt::OUTCOME_ACCEPTED => 'success',
                        StorefrontCheckoutAttempt::OUTCOME_BLOCKED => 'danger',
                        StorefrontCheckoutAttempt::OUTCOME_OBSERVED => 'warning',
                        StorefrontCheckoutAttempt::OUTCOME_PENDING_PAYMENT => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('cart_total')
                    ->label(__('Cart total'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->description(fn (StorefrontCheckoutAttempt $record): ?string => $record->payment_method ? __('Payment').': '.$record->payment_method : null)
                    ->sortable(),
                TextColumn::make('violations')
                    ->label(__('Policy signals'))
                    ->state(fn (StorefrontCheckoutAttempt $record): string => is_array($record->violations)
                        ? collect($record->violations)->keys()->map(fn (string $key): string => static::signalLabel($key))->implode(', ')
                        : '-')
                    ->placeholder('-')
                    ->limit(48)
                    ->wrap(),
                TextColumn::make('required_advance')
                    ->label(__('Required advance'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('email_mask')
                    ->label(__('Email'))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('courier_success_ratio')
                    ->label(__('Courier success'))
                    ->suffix('%')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('advance_reasons')
                    ->label(__('Advance reasons'))
                    ->state(fn (StorefrontCheckoutAttempt $record): string => is_array($record->advance_reasons)
                        ? collect($record->advance_reasons)->keys()->map(fn (string $key): string => static::signalLabel($key))->implode(', ')
                        : '-')
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('policy_mode')
                    ->label(__('Mode'))
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.storefront.attempt-card')
                    ->label('')
                    ->hiddenFrom('xl')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
            ]);
    }

    /**
     * @return array<string, string>
     */
    public static function outcomeLabels(): array
    {
        return [
            StorefrontCheckoutAttempt::OUTCOME_ALLOWED => __('Allowed'),
            StorefrontCheckoutAttempt::OUTCOME_OBSERVED => __('Observed'),
            StorefrontCheckoutAttempt::OUTCOME_BLOCKED => __('Blocked'),
            StorefrontCheckoutAttempt::OUTCOME_PENDING_PAYMENT => __('Pending payment'),
            StorefrontCheckoutAttempt::OUTCOME_ACCEPTED => __('Accepted'),
        ];
    }

    /** "invalid_phone" reads as the translated "Invalid phone" in the table and the phone card. */
    public static function signalLabel(string $key): string
    {
        return __(str($key)->replace('_', ' ')->headline()->toString());
    }

    public static function canViewAny(): bool
    {
        return Schema::hasTable('storefront_checkout_attempts') && (Auth::user()?->hasPermission('sales.view') ?? false);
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
        return ['index' => ListStorefrontCheckoutAttempts::route('/')];
    }
}
