<?php

namespace App\Filament\Resources\StorefrontBlogSubscribers\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\Pages\TrashedRecords;
use App\Filament\Resources\StorefrontBlogSubscribers\StorefrontBlogSubscriberResource;
use App\Support\InfoTip;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ListStorefrontBlogSubscribers extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = StorefrontBlogSubscriberResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Blog subscribers'),
            __('E-mail addresses that subscribed to the blog on the website. Download them as CSV to use in a mailing tool; the ERP does not mail them yet.'),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            TrashedRecords::linkAction(StorefrontBlogSubscriberResource::class),
            Action::make('exportCsv')
                ->label(__('Download CSV'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(route('storefront-blog-subscribers.export')),
        ];
    }
}
