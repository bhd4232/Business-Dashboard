<?php

namespace App\Filament\Resources\StorefrontCheckoutAttempts;

use App\Filament\Clusters\Storefront;
use App\Filament\Resources\StorefrontCheckoutAttempts\Pages\ListStorefrontCheckoutAttempts;
use App\Filament\Support\PhoneCardColumn;
use App\Models\StorefrontCheckoutAttempt;
use App\Models\StorefrontPaymentMethod;
use App\Models\StorefrontSetting;
use App\Support\Lang;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class StorefrontCheckoutAttemptResource extends Resource
{
    protected static ?string $model = StorefrontCheckoutAttempt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $cluster = Storefront::class;

    protected static ?string $navigationLabel = 'Checkout Attempts';

    protected static ?int $navigationSort = 8;

    public static function getModelLabel(): string
    {
        return __('storefront checkout attempt');
    }

    public static function getPluralModelLabel(): string
    {
        return __('storefront checkout attempts');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                PhoneCardColumn::make(fn (StorefrontCheckoutAttempt $record): array => [
                    'title' => $record->phone_mask ?: '-',
                    'badge' => static::outcomeLabel($record->outcome),
                    'badgeColor' => static::outcomeColor($record->outcome),
                    'meta' => [
                        LocalTime::dateTime($record->created_at),
                        MoneyFormatter::screenCurrency($record->cart_total),
                        static::paymentLabel($record->payment_method),
                        $record->order?->order_number,
                    ],
                    'note' => is_array($record->violations) ? implode(', ', array_keys($record->violations)) : null,
                ]),
                TextColumn::make('created_at')->label(__('Attempted'))->dateTime()->sortable(),
                TextColumn::make('phone_mask')->label(__('Phone'))->placeholder('-')->searchable(),
                TextColumn::make('email_mask')->toggleable(isToggledHiddenByDefault: true)->label(__('Email'))->placeholder('-'),
                TextColumn::make('ip_mask')->toggleable(isToggledHiddenByDefault: true)->label(__('IP'))->placeholder('-'),
                TextColumn::make('outcome')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => static::outcomeLabel($state))
                    ->color(fn (string $state): string => static::outcomeColor($state)),
                TextColumn::make('violations')
                    ->label(__('Policy signals'))
                    ->formatStateUsing(fn ($state): string => is_array($state) ? collect($state)->keys()->implode(', ') : '-')
                    ->wrap(),
                TextColumn::make('courier_success_ratio')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label(__('Courier success'))
                    ->suffix('%')
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('required_advance')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label(__('Required advance'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable(),
                TextColumn::make('advance_reasons')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->label(__('Advance reasons'))
                    ->formatStateUsing(fn ($state): string => is_array($state) ? collect($state)->keys()->implode(', ') : '-')
                    ->wrap(),
                TextColumn::make('cart_total')->label(__('Cart total'))->moneyWithoutTrailingZeroes('BDT')->sortable(),
                TextColumn::make('payment_method')->toggleable(isToggledHiddenByDefault: true)->label(__('Payment'))->badge()->formatStateUsing(fn (string $state): string => static::paymentLabel($state))->placeholder('-'),
                TextColumn::make('order.order_number')->label(__('Order'))->searchable()->placeholder('-'),
                TextColumn::make('policy_mode')->toggleable(isToggledHiddenByDefault: true)->label(__('Mode'))->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(StorefrontSetting::CHECKOUT_POLICY_MODES)[$state] ?? $state),
            ])
            ->filters([
                SelectFilter::make('outcome')->options([
                    StorefrontCheckoutAttempt::OUTCOME_ALLOWED => __('Allowed'),
                    StorefrontCheckoutAttempt::OUTCOME_OBSERVED => __('Observed'),
                    StorefrontCheckoutAttempt::OUTCOME_BLOCKED => __('Blocked'),
                    StorefrontCheckoutAttempt::OUTCOME_PENDING_PAYMENT => __('Pending payment'),
                    StorefrontCheckoutAttempt::OUTCOME_ACCEPTED => __('Accepted'),
                ]),
            ]);
    }

    public static function outcomeLabel(string $outcome): string
    {
        return match ($outcome) {
            StorefrontCheckoutAttempt::OUTCOME_ACCEPTED => __('Accepted'),
            StorefrontCheckoutAttempt::OUTCOME_ALLOWED => __('Allowed'),
            StorefrontCheckoutAttempt::OUTCOME_BLOCKED => __('Blocked'),
            StorefrontCheckoutAttempt::OUTCOME_OBSERVED => __('Observed'),
            StorefrontCheckoutAttempt::OUTCOME_PENDING_PAYMENT => __('Waiting for payment'),
            default => $outcome,
        };
    }

    public static function outcomeColor(string $outcome): string
    {
        return match ($outcome) {
            StorefrontCheckoutAttempt::OUTCOME_ACCEPTED => 'success',
            StorefrontCheckoutAttempt::OUTCOME_BLOCKED => 'danger',
            StorefrontCheckoutAttempt::OUTCOME_OBSERVED => 'warning',
            StorefrontCheckoutAttempt::OUTCOME_PENDING_PAYMENT => 'info',
            default => 'gray',
        };
    }

    /** The stored checkout value ('cod', 'online_gateway', 'manual:ID') in the reader's words. */
    public static function paymentLabel(?string $value): ?string
    {
        return match (true) {
            blank($value) => null,
            $value === StorefrontPaymentMethod::TYPE_COD => __('Cash on Delivery'),
            $value === StorefrontPaymentMethod::TYPE_ONLINE_GATEWAY => __('Paid online'),
            str_starts_with($value, StorefrontPaymentMethod::TYPE_MANUAL.':') => StorefrontPaymentMethod::withoutGlobalScopes()->withTrashed()->find((int) Str::after($value, ':'))?->name ?? __('Manual'),
            default => $value,
        };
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
