<?php

namespace App\Filament\Tables\Columns;

use App\Filament\Support\LocalizesDateDigits;
use Filament\Tables\Columns\TextColumn;

/** Bound over Filament's TextColumn in AppServiceProvider: date columns show Bangla digits in Bangla. */
class LocalizedTextColumn extends TextColumn
{
    use LocalizesDateDigits;
}
