<?php

namespace App\Filament\Resources\ImsWebReleases\Pages;

use App\Filament\Concerns\HasCardListPage;
use App\Filament\Resources\ImsWebReleases\ImsWebReleaseResource;
use App\Support\InfoTip;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ListImsWebReleases extends ListRecords
{
    use HasCardListPage;

    protected static string $resource = ImsWebReleaseResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('iPhone app releases'),
            __('The ZamZam One app for iPhone runs from this server at /zamzam-one/: open it in Safari and choose Add to Home Screen. Every push to main builds it and the new build goes live at once; phones get it the next time the app is opened. CI uses the same upload token as the Android app (Settings > App releases). Make live switches back to an earlier build.'),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openApp')
                ->label(__('Open the app'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(url('/zamzam-one/'), shouldOpenInNewTab: true),
        ];
    }
}
