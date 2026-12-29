<?php

namespace App\Filament\Resources\CourierStatusLogs\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\CourierStatusLogs\CourierStatusLogResource;
use Filament\Resources\Pages\ListRecords;

class ListCourierStatusLogs extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = CourierStatusLogResource::class;
}
