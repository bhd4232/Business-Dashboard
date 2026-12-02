<?php

namespace App\Filament\Resources\StorefrontBlogSubscribers\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\StorefrontBlogSubscribers\StorefrontBlogSubscriberResource;
use Filament\Resources\Pages\ListRecords;

class ListStorefrontBlogSubscribers extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontBlogSubscriberResource::class;
}
