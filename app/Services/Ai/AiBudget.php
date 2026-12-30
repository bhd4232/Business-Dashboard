<?php

namespace App\Services\Ai;

use App\Filament\Pages\AiUsage as AiUsagePage;
use App\Models\AiUsageLog;
use App\Models\Company;
use App\Services\BusinessNotificationService;
use App\Services\Crm\AiSettingsService;
use App\Support\BanglaDigits;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * A company's monthly AI budget in US dollars and the default token prices used to estimate cost. Kept in
 * companies.settings under ai_tools.budget. No budget (0) means nothing is ever stopped; blocking is off unless a
 * super admin turns it on.
 */
class AiBudget
{
    public const SETTINGS_PATH = 'ai_tools.budget';

    /** Super admins are told once a month when this much of the budget is used. */
    private const WARN_AT = [100, 80];

    /** @var array<string, string> features priced by a tool's own token prices, before the company's default prices */
    private const PRICED_BY = [
        AiUsage::MESSAGING => AiSettingsService::TOOL_MESSAGING,
        AiUsage::SUPPORT_CHAT => AiSettingsService::TOOL_MESSAGING,
        AiUsage::EMAIL_SUGGEST => AiSettingsService::TOOL_MESSAGING,
        AiUsage::EMAIL_AUTO => AiSettingsService::TOOL_MESSAGING,
        AiUsage::AD_ASSISTANT => AiSettingsService::TOOL_AD_ASSISTANT,
        AiUsage::LANDING_PAGE => AiSettingsService::TOOL_LANDING_PAGE,
        AiUsage::ORDER_AUTOFILL => AiSettingsService::TOOL_ORDER_AUTOFILL,
        AiUsage::CONTENT => AiSettingsService::TOOL_CONTENT,
    ];

    /** @return array{monthly_budget_usd: float, block_over_budget: bool, input_cost_per_million: float, output_cost_per_million: float} */
    public function settings(Company $company): array
    {
        $stored = (array) data_get($company->settings, self::SETTINGS_PATH, []);

        return [
            'monthly_budget_usd' => max(0, (float) ($stored['monthly_budget_usd'] ?? 0)),
            'block_over_budget' => (bool) ($stored['block_over_budget'] ?? false),
            'input_cost_per_million' => max(0, (float) ($stored['input_cost_per_million'] ?? 0)),
            'output_cost_per_million' => max(0, (float) ($stored['output_cost_per_million'] ?? 0)),
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function save(Company $company, array $data): void
    {
        $settings = (array) $company->settings;
        data_set($settings, self::SETTINGS_PATH, [
            'monthly_budget_usd' => max(0, round((float) ($data['monthly_budget_usd'] ?? 0), 2)),
            'block_over_budget' => (bool) ($data['block_over_budget'] ?? false),
            'input_cost_per_million' => max(0, round((float) ($data['input_cost_per_million'] ?? 0), 4)),
            'output_cost_per_million' => max(0, round((float) ($data['output_cost_per_million'] ?? 0), 4)),
        ]);
        $company->forceFill(['settings' => $settings])->save();
    }

    /** The first moment of this month, in the company's working time. */
    public function monthStart(): Carbon
    {
        return now(LocalTime::zone())->startOfMonth();
    }

    public function spent(int $companyId): float
    {
        return (float) AiUsageLog::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('created_at', '>=', $this->monthStart())
            ->sum('cost_usd');
    }

    public function blocks(int $companyId): bool
    {
        $company = Company::query()->find($companyId);

        if ($company === null) {
            return false;
        }

        $settings = $this->settings($company);

        return $settings['block_over_budget']
            && $settings['monthly_budget_usd'] > 0
            && $this->spent($companyId) >= $settings['monthly_budget_usd'];
    }

    /** The estimated price of a text call, or null when no price is set. */
    public function textCost(int $companyId, string $feature, int $inputTokens, int $outputTokens): ?float
    {
        $company = Company::query()->find($companyId);

        if ($company === null) {
            return null;
        }

        $input = $output = 0.0;

        if (isset(self::PRICED_BY[$feature])) {
            $tool = app(AiSettingsService::class)->all($company, self::PRICED_BY[$feature]);
            [$input, $output] = [(float) $tool['input_cost_per_million'], (float) $tool['output_cost_per_million']];
        }

        if ($input <= 0 && $output <= 0) {
            $defaults = $this->settings($company);
            [$input, $output] = [$defaults['input_cost_per_million'], $defaults['output_cost_per_million']];
        }

        if ($input <= 0 && $output <= 0) {
            return null;
        }

        return round(($inputTokens * $input + $outputTokens * $output) / 1_000_000, 6);
    }

    /** Tells the super admins, once a month each, that 80% and then all of the budget is used. */
    public function warnIfSpent(int $companyId): void
    {
        $company = Company::query()->find($companyId);
        $settings = $company === null ? null : $this->settings($company);

        if ($settings === null || $settings['monthly_budget_usd'] <= 0) {
            return;
        }

        $spent = $this->spent($companyId);
        $percent = (int) floor($spent / $settings['monthly_budget_usd'] * 100);
        $month = $this->monthStart()->format('Y-m');

        foreach (self::WARN_AT as $mark) {
            if ($percent < $mark) {
                continue;
            }

            if (Cache::add("ai-budget:{$companyId}:{$month}:{$mark}", true, now()->addDays(40))) {
                $body = __(':company has used $:spent of its $:budget AI budget this month.', [
                    'company' => $company->name,
                    'spent' => BanglaDigits::numberFormat($spent, 2),
                    'budget' => BanglaDigits::numberFormat($settings['monthly_budget_usd'], 2),
                ]);

                if ($mark === 100 && $settings['block_over_budget']) {
                    $body .= ' '.__('AI calls are stopped until next month or until the budget is raised.');
                }

                app(BusinessNotificationService::class)->notifySuperAdmins(
                    'ai-budget',
                    __('AI budget: :percent% used', ['percent' => BanglaDigits::numberFormat($mark)]),
                    $body,
                    ['company_id' => (string) $companyId],
                    AiUsagePage::getUrl(panel: 'admin'),
                    __('Open AI usage'),
                );
            }

            return;
        }
    }
}
