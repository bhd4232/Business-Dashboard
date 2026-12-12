<?php

namespace App\Filament\Resources\DeploymentErrors\Pages;

use App\Filament\Concerns\HasSettingsPageDesign;
use App\Filament\Resources\DeploymentErrors\DeploymentErrorResource;
use Filament\Resources\Pages\ListRecords;

class ListDeploymentErrors extends ListRecords
{
    use HasSettingsPageDesign;

    protected static string $resource = DeploymentErrorResource::class;
}