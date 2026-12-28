<?php

namespace App\Filament\Resources\StorefrontFaqs\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontFaqs\StorefrontFaqResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontFaqs extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontFaqResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontFaqResource::class),
            CreateAction::make(),
        ];
    }

    /** The title is the tab's name ("সাধারণ জিজ্ঞাসা"), not the model's word for one row. */
    public function getTitle(): string
    {
        return __('FAQ');
    }
}
