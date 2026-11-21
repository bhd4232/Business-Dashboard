<?php

namespace App\Filament\Resources\Accounts\Schemas;

use App\Models\Account;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use App\Support\Lang;

class AccountInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Account'))
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('name'),
                    TextEntry::make('type')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => Lang::map(Account::TYPES)[$state] ?? $state),
                    IconEntry::make('is_active')->boolean(),
                ])->columns(2),
            Section::make(__('Balance'))
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('balance')
                        ->label(__('Balance'))
                        ->state(fn (Account $record): float => $record->balance())
                        ->moneyWithoutTrailingZeroes('BDT'),
                ]),
        ]);
    }
}
