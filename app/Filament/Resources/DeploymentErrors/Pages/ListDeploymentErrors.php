<?php

namespace App\Filament\Resources\DeploymentErrors\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\DeploymentErrors\DeploymentErrorResource;
use Filament\Resources\Pages\ListRecords;

class ListDeploymentErrors extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = DeploymentErrorResource::class;
}
