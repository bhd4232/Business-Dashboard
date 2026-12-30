<?php

namespace App\Filament\Resources\StorefrontBlogPosts\Pages;

use App\Filament\Concerns\HasStickyHeaderFormActions;
use App\Filament\Forms\BanglaCompanion;
use App\Filament\Resources\StorefrontBlogPosts\StorefrontBlogPostResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStorefrontBlogPost extends CreateRecord
{
    use HasStickyHeaderFormActions;

    protected static string $resource = StorefrontBlogPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BanglaCompanion::translateAllAction(),
            $this->getStickySaveFormAction(),
        ];
    }
}
