<?php

namespace App\Filament\Resources\QuickReplies\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\QuickReplies\QuickReplyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateQuickReply extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = QuickReplyResource::class;

    public function getTitle(): string
    {
        return __('New quick reply');
    }

    protected function getHeaderActions(): array
    {
        return [$this->getStickySaveFormAction()];
    }
}
