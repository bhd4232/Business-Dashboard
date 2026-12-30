<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Models\AiUsageLog;
use App\Services\Ai\AiBudget;
use App\Services\Ai\AiUsage;
use App\Services\CompanyContext;
use App\Support\BanglaDigits;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** This month's AI cost against the budget, and what did not work. Shown on Reports → AI usage. */
class AiUsageOverview extends StatsOverviewWidget
{
    use GuardsWidgetRendering;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()?->canAccessReports() ?? false;
    }

    public function getHeading(): ?string
    {
        return __('This month');
    }

    protected function getStats(): array
    {
        $company = app(CompanyContext::class)->company();

        if ($company === null) {
            return [Stat::make(__('AI cost'), __('Select a company'))];
        }

        $budget = app(AiBudget::class);
        $settings = $budget->settings($company);
        $spent = $budget->spent((int) $company->getKey());
        $month = AiUsageLog::query()->where('created_at', '>=', $budget->monthStart());
        $unpriced = (clone $month)->whereNull('cost_usd')->where('status', AiUsage::OK)->count();
        $limit = $settings['monthly_budget_usd'];

        return [
            Stat::make(__('Estimated cost (USD)'), BanglaDigits::numberFormat($spent, 2))
                ->description($limit > 0
                    ? __(':percent% of the $:budget budget', [
                        'percent' => BanglaDigits::numberFormat($spent / $limit * 100),
                        'budget' => BanglaDigits::numberFormat($limit, 2),
                    ])
                    : __('No monthly budget set'))
                ->color($limit > 0 && $spent >= $limit ? 'danger' : ($limit > 0 && $spent >= $limit * 0.8 ? 'warning' : 'success')),
            Stat::make(__('AI calls'), BanglaDigits::numberFormat((clone $month)->where('status', '!=', AiUsage::BLOCKED)->count()))
                ->description($unpriced > 0 ? __(':count without a price, so not in the cost', ['count' => BanglaDigits::number($unpriced)]) : null),
            Stat::make(__('Did not work'), BanglaDigits::numberFormat((clone $month)->whereIn('status', [AiUsage::FAILED, AiUsage::CUT_OFF, AiUsage::REFUSED])->count())),
            Stat::make(__('Stopped by budget'), BanglaDigits::numberFormat((clone $month)->where('status', AiUsage::BLOCKED)->count())),
        ];
    }
}
