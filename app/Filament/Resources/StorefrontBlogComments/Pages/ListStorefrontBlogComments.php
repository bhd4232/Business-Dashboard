<?php

namespace App\Filament\Resources\StorefrontBlogComments\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontBlogComments\StorefrontBlogCommentResource;
use App\Models\StorefrontBlogComment;
use App\Support\InfoTip;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListStorefrontBlogComments extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontBlogCommentResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Blog comments'),
            __('Comments and replies visitors wrote under the blog posts of the website. A comment shows on the website at once; hide it, or set it to wait for approval, to take it off. The author\'s e-mail is never shown on the website.'),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontBlogCommentResource::class),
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
        $tabs = ['all' => Tab::make(__('All'))];

        foreach (StorefrontBlogComment::STATUSES as $status => $label) {
            $tabs[$status] = Tab::make(__($label))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));
        }

        return $tabs;
    }
}
