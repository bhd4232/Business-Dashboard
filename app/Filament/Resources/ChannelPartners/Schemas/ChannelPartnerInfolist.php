<?php

namespace App\Filament\Resources\ChannelPartners\Schemas;

use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class ChannelPartnerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('filament.channel-partners.view-head')->columnSpanFull(),
            View::make('filament.channel-partners.view-facts')->columnSpanFull(),
            View::make('filament.channel-partners.view-details')->columnSpanFull(),
        ]);
    }
}
