<?php

namespace App\Filament\Infolists\Components;

use App\Filament\Support\LocalizesDateDigits;
use Filament\Infolists\Components\TextEntry;

/** Bound over Filament's TextEntry in AppServiceProvider: date entries show Bangla digits in Bangla. */
class LocalizedTextEntry extends TextEntry
{
    use LocalizesDateDigits;
}
