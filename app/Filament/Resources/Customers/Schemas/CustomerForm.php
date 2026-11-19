<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Filament\Forms\Components\CustomerSourceSelect;
use App\Filament\Forms\Components\CustomerTypeSelect;
use App\Filament\Forms\Components\EmailInput;
use App\Filament\Forms\Components\PhoneInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Customer Information'))
                    ->icon('heroicon-o-user')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-customer-info'])
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),

                        PhoneInput::make(),

                        EmailInput::make(),

                        CustomerTypeSelect::make(),

                        CustomerSourceSelect::make(),

                        Toggle::make('is_active')
                            ->label(__('Active'))
                            ->default(true),
                    ])
                    ->columns(2),

                Section::make(__('Balance'))
                    ->icon('heroicon-o-banknotes')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-customer-balance'])
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('opening_balance')
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->required(),

                        TextInput::make('current_balance')
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->disabled()
                            ->dehydrated(false)
                            ->infoTip(__('Current balance is updated from confirmed, processing, and completed invoices.')),
                    ])
                    ->columns(2),

                Section::make(__('Address'))
                    ->icon('heroicon-o-map-pin')
                    ->extraAttributes(['class' => 'zz-pv zz-pf-card zz-pf-customer-address'])
                    ->columnSpanFull()
                    ->collapsible()
                    ->persistCollapsed()
                    ->schema([
                        Textarea::make('address')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
