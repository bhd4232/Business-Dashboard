<?php

namespace App\Filament\Resources\Resellers\Actions;

use App\Models\Customer;
use App\Services\ResellerStaffEntryService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * "Open portal as reseller": one click opens the reseller portal in a new tab, signed in as that reseller, so staff
 * can set things up for a reseller who does not understand (owner request 2026-11-07). A plain link to the dashboard
 * route, so the browser opens the tab itself (no pop-up blocker). Needs the permission to edit customers.
 */
class ResellerPortalOpenAction
{
    public static function make(): Action
    {
        return Action::make('portalOpen')
            ->label(__('Open portal as reseller'))
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->tooltip(__('Opens the reseller portal in a new tab, signed in as this reseller, so you can set it up for them. What you do is recorded under your name.'))
            ->url(fn (Customer $record): string => route('reseller.portal-open', $record))
            ->openUrlInNewTab()
            ->visible(fn (Customer $record): bool => Auth::user() !== null && app(ResellerStaffEntryService::class)->mayOpen(Auth::user(), $record));
    }
}
