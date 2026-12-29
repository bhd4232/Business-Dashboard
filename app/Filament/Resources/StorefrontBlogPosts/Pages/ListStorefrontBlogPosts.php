<?php

namespace App\Filament\Resources\StorefrontBlogPosts\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontBlogPosts\StorefrontBlogPostResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontBlogPosts extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontBlogPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontBlogPostResource::class),
            CreateAction::make(),
        ];
    }
}
