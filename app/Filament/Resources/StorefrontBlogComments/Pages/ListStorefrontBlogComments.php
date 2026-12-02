<?php

namespace App\Filament\Resources\StorefrontBlogComments\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\StorefrontBlogComments\StorefrontBlogCommentResource;
use App\Models\StorefrontBlogComment;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ListStorefrontBlogComments extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = StorefrontBlogCommentResource::class;

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function getTabs(): array
    {
        $all = StorefrontBlogComment::query();

        return [
            'all' => Tab::make(__('All'))->badge((clone $all)->count()),
            'shown' => Tab::make(__('Shown'))
                ->badge((clone $all)->where('status', StorefrontBlogComment::STATUS_APPROVED)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', StorefrontBlogComment::STATUS_APPROVED)),
            'hidden' => Tab::make(__('Hidden'))
                ->badge((clone $all)->where('status', StorefrontBlogComment::STATUS_HIDDEN)->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', StorefrontBlogComment::STATUS_HIDDEN)),
        ];
    }
}
