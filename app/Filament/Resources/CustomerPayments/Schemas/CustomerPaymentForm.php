<?php

namespace App\Filament\Resources\CustomerPayments\Schemas;

use App\Models\Account;
use App\Models\CustomerPayment;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class CustomerPaymentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Payment'))
                ->icon('heroicon-o-banknotes')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    Select::make('customer_id')
                        ->label(__('Customer'))
                        ->relationship('customer', 'name', fn ($query) => $query->where('is_active', true))
                        ->searchable()
                        ->required(),
                    TextInput::make('amount')->numeric()->prefix('৳')->minValue(0.01)->required(),

                    // The payment method is the account the money came into
                    // (Cash, bKash, bank… from the Accounts page); the generic
                    // method is filled in from that account's type.
                    Select::make('account_id')
                        ->label(__('Payment Method'))
                        ->relationship('account', 'name', fn ($query) => $query->manual()->where('is_active', true))
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn ($state, Set $set) => $set('method', self::methodForAccount($state)))
                        ->infoTip(__('The account the payment was received into. Its balance updates automatically.')),
                    DatePicker::make('payment_date')->default(now())->required(),
                    Hidden::make('method')->default('cash'),
                    TextInput::make('reference')->maxLength(255),

                    Textarea::make('note')->rows(2)->columnSpanFull(),

                    // Filled in by itself; here for the rare time it has to match a paper slip.
                    TextInput::make('payment_number')
                        ->label(__('Payment Number'))
                        ->default(fn (): string => CustomerPayment::nextPaymentNumber())
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                ])->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    protected static function methodForAccount(mixed $accountId): string
    {
        $type = filled($accountId) ? Account::query()->whereKey($accountId)->value('type') : null;

        return array_key_exists((string) $type, CustomerPayment::METHODS) ? $type : 'other';
    }
}
