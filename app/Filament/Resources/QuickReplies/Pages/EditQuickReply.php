<?php

namespace App\Filament\Resources\QuickReplies\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Resources\QuickReplies\QuickReplyResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditQuickReply extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = QuickReplyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getStickySaveFormAction(),
            DeleteAction::make(),
        ];
    }
}
