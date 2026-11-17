<?php

namespace App\Filament\Resources\Accounts\Schemas;

use App\Models\Account;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Account'))
                ->icon('heroicon-o-wallet')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    Select::make('type')->options(array_map(fn (string $label): string => __($label), Account::MANUAL_TYPES))->default('cash')->required(),
                    Toggle::make('is_active')->label('Active')->default(true),
                ])->columns(2),
            Section::make(__('Balance'))
                ->icon('heroicon-o-banknotes')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->schema([
                    TextInput::make('current_balance')
                        ->label('Balance')
                        ->numeric()
                        ->prefix('৳')
                        ->disabled()
                        ->dehydrated(false),
                ]),
        ]);
    }
}
