<?php

namespace App\Filament\Resources\ChannelPartners\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\ChannelPartners\ChannelPartnerResource;
use Filament\Resources\Pages\CreateRecord;

class CreateChannelPartner extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = ChannelPartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
