<?php

namespace App\Filament\Resources\WebsiteFormCaptures\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\WebsiteFormCaptures\WebsiteFormCaptureResource;
use App\Models\WebsiteFormCapture;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListWebsiteFormCaptures extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = WebsiteFormCaptureResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'follow_up';
    }

    public function getTabs(): array
    {
        $all = WebsiteFormCapture::query();
        $tab = fn (string $label, array $statuses, string $color) => Tab::make(__($label))
            ->badge((clone $all)->whereIn('status', $statuses)->count())
            ->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', $statuses));

        return [
            'follow_up' => $tab('Needs follow-up', [WebsiteFormCapture::STATUS_ABANDONED], 'danger'),
            'typing' => $tab('Still typing', [WebsiteFormCapture::STATUS_CAPTURED], 'warning'),
            'contacted' => $tab('Contacted', [WebsiteFormCapture::STATUS_CONTACTED], 'info'),
            'converted' => $tab('Became a lead', [WebsiteFormCapture::STATUS_CONVERTED], 'success'),
            'closed' => $tab('Dismissed or spam', [WebsiteFormCapture::STATUS_DISMISSED, WebsiteFormCapture::STATUS_SPAM], 'gray'),
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
        ];
    }
}
