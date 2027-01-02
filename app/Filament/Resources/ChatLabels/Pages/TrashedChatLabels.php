<?php

namespace App\Filament\Resources\ChatLabels\Pages;

use App\Filament\Resources\ChatLabels\ChatLabelResource;
use App\Filament\Resources\Pages\TrashedRecords;

/** Deleted chat labels; restoring one brings it back on every customer that had it. */
class TrashedChatLabels extends TrashedRecords
{
    protected static string $resource = ChatLabelResource::class;
}
