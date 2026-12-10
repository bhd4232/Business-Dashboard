<?php

namespace App\Filament\Resources\AgreementTemplates\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\AgreementTemplates\AgreementTemplateResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListAgreementTemplates extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = AgreementTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(AgreementTemplateResource::class),
            CreateAction::make()->extraAttributes(['data-header-pinned' => true]),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }
}
