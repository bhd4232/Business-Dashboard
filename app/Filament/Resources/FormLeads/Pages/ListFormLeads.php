<?php

namespace App\Filament\Resources\FormLeads\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\FormLeads\FormLeadResource;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Models\FormLead;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The tabs of the website's own list: Open (not sent, or contacted), Contacted, Converted, Dismissed, All.
 */
class ListFormLeads extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = FormLeadResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Unfinished forms'),
            __('Visitors who typed their phone or e-mail into a form of the website but did not send it. A form becomes "Not sent" 15 minutes after the last key press and the CRM staff are told, unless the number or address is already a customer or a lead. Forms never converted are removed after 90 days.'),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(FormLeadResource::class),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $listed = FormLeadResource::getEloquentQuery();

        return [
            'open' => Tab::make(__('Open'))
                ->badge((clone $listed)->open()->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->open()),
            'contacted' => Tab::make(__('Contacted'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', FormLead::STATUS_CONTACTED)),
            'converted' => Tab::make(__('Converted'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', FormLead::STATUS_CONVERTED)),
            'dismissed' => Tab::make(__('Dismissed'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', FormLead::STATUS_DISMISSED)),
            'all' => Tab::make(__('All')),
        ];
    }
}
