<?php

namespace App\Filament\Resources\Accounts\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class AccountInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.accounts.view-head')->columnSpanFull(),
            View::make('filament.accounts.view-facts')->columnSpanFull(),
        ]);
    }
}
