<?php

namespace App\Filament\Schemas;

use App\Filament\Support\LocalizesCountBadge;
use Filament\Schemas\Components\Tabs\Tab;

/** Filament's Tab with its count badge in Bangla digits in Bangla (owner request 2026-11-18). */
class LocalizedTab extends Tab
{
    use LocalizesCountBadge;
}
