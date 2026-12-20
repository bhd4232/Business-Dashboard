<?php

namespace App\Filament\Resources\StorefrontSearchTerms\Pages;

use App\Filament\Resources\StorefrontSearchTerms\StorefrontSearchTermResource;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListStorefrontSearchTerms extends ListRecords
{
    protected static string $resource = StorefrontSearchTermResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Trending searches'),
            __('Words visitors searched on the website and in the reseller stores, most searched first. The Market Hub home page shows the top words as "Trending search" chips. Switch a word to Hidden to keep it off the website.'),
        );
    }
}
