<?php

namespace App\Filament\Resources\StorefrontBlogPosts\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontBlogPosts\StorefrontBlogPostResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStorefrontBlogPost extends EditRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontBlogPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            DeleteAction::make(),
            $this->getStickySaveFormAction(),
        ];
    }
}
