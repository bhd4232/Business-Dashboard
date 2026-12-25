<?php

namespace App\Filament\Resources\ResellerTeamApplications\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ResellerTeamApplications\ResellerTeamApplicationResource;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class ListResellerTeamApplications extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerTeamApplicationResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Team leader applications'),
            __('Resellers with enough delivered orders ask here to become a team leader. An approved leader brings new resellers in with their own link and gets a share when those resellers\' orders are delivered. The conditions are in Reseller Settings → Team.'),
        );
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
