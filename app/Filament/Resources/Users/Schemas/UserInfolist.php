<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Resources\Users\Tables\UsersTable;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('User'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('email'),
                        TextEntry::make('role')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => UsersTable::roleName($state)),
                        TextEntry::make('companies.name')
                            ->label(__('Companies'))
                            ->badge()
                            ->separator(','),
                        IconEntry::make('is_active')
                            ->label(__('Active'))
                            ->boolean(),
                    ])
                    ->columns(2),

                Section::make(__('Timestamps'))
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('created_at')->dateTime(),
                        TextEntry::make('updated_at')->dateTime(),
                    ])
                    ->columns(2),
            ]);
    }
}
