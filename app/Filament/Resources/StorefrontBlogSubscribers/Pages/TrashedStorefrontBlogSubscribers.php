<?php

namespace App\Filament\Resources\StorefrontBlogSubscribers\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontBlogSubscribers\StorefrontBlogSubscriberResource;

/**
 * Deleted blog subscribers. They are left out of the CSV; an address that subscribes again on the website is brought
 * back from here.
 */
class TrashedStorefrontBlogSubscribers extends TrashedRecords
{
    protected static string $resource = StorefrontBlogSubscriberResource::class;
}
