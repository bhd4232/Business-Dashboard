<?php

namespace App\Filament\Resources\ConversationChannels\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\ConversationChannels\ConversationChannelResource;
use Filament\Resources\Pages\CreateRecord;

class CreateConversationChannel extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = ConversationChannelResource::class;

    public function getTitle(): string
    {
        return __('New chat channel');
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
