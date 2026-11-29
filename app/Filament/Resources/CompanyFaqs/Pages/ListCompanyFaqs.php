<?php

namespace App\Filament\Resources\CompanyFaqs\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\CompanyFaqs\CompanyFaqResource;
use App\Filament\Resources\Pages\TrashedRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListCompanyFaqs extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = CompanyFaqResource::class;

    public function getTitle(): string
    {
        return __('FAQs');
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(CompanyFaqResource::class),
            CreateAction::make()
                ->label(__('New FAQ'))
                ->extraAttributes(['data-header-pinned' => true]),
        ];
    }
}
