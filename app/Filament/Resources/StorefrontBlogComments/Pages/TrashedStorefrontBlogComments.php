<?php

namespace App\Filament\Resources\StorefrontBlogComments\Pages;

use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontBlogComments\StorefrontBlogCommentResource;

/**
 * Deleted blog comments. A comment here is not on the website; restored, it shows again if it was approved.
 */
class TrashedStorefrontBlogComments extends TrashedRecords
{
    protected static string $resource = StorefrontBlogCommentResource::class;
}
