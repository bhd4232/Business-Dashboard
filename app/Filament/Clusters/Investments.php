<?php

namespace App\Filament\Clusters;

use App\Models\Company;
use App\Services\CompanyContext;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;

class Investments extends NavigationCluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $navigationLabel = 'Investments';

    protected static ?int $navigationSort = 9;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('investments.view') ?? false;
    }

    /**
     * IMS v2 (IMS-V2/PLAN.md Q2): a company that runs IMS on its own domain works with investors in the IMS office, so
     * the ERP menu shows one link there instead of the investor pages. That company on the admin panel, or null.
     */
    public static function imsOfficeCompany(): ?Company
    {
        $context = app(CompanyContext::class);
        $company = $context->isAllCompanies() ? null : $context->company();

        return Filament::getCurrentPanel()?->getId() === 'admin' && $company?->imsIsLive() ? $company : null;
    }
}
