<?php

namespace App\Filament\Resources\ResellerLevels\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\ResellerLevels\ResellerLevelResource;
use App\Services\CompanyContext;
use App\Support\InfoTip;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

class ManageResellerLevels extends ManageRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerLevelResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Reseller levels'),
            __('Name the levels you want, for example Bronze, Silver and Gold, then give each reseller a level on their page. A level can lower the return charge and minimum withdrawal; empty means the company amount.'),
        );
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
            TrashedRecords::linkAction(ResellerLevelResource::class),
            CreateAction::make()
                ->label(__('New level'))
                ->extraAttributes(['data-header-pinned' => true])
                ->visible(fn (): bool => ResellerLevelResource::canCreate())
                ->mutateDataUsing(function (array $data): array {
                    $companyId = app(CompanyContext::class)->id();

                    // A level belongs to one company: with "all companies" chosen there is none to put it in.
                    if (! $companyId) {
                        throw ValidationException::withMessages(['name' => __('Choose a company first: reseller levels belong to one company.')]);
                    }

                    return $data + ['company_id' => $companyId];
                }),
        ];
    }
}
