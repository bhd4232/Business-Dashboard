<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Courier;
use App\Services\CustomerRiskSettingsService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class CustomerRiskSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Risk Settings';

    protected static ?int $navigationSort = 9;

    protected static ?string $title = 'Risk Rule Settings';

    protected string $view = 'filament.pages.customer-risk-settings';

    public array $settings = [];

    public function mount(CustomerRiskSettingsService $service): void
    {
        $this->settings = $service->all();
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public function save(CustomerRiskSettingsService $service): void
    {
        $this->validate([
            'settings.*' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        $service->save($this->settings);
        $this->settings = $service->all();

        Notification::make()
            ->title(__('Risk rule settings saved'))
            ->success()
            ->send();
    }

    public function labels(): array
    {
        return [
            'high_cod_amount' => __('High COD first-order amount'),
            'high_return_ratio_threshold' => __('High return ratio threshold (%)'),
            'low_success_total_orders' => __('Low success minimum courier orders'),
            'low_success_ratio_threshold' => __('Low success threshold (%)'),
            'high_return_ratio_deduction' => __('High return ratio deduction'),
            'low_success_ratio_deduction' => __('Low success ratio deduction'),
            'phone_multiple_names_deduction' => __('Same phone / multiple names deduction'),
            'high_cod_first_order_deduction' => __('High COD first-order deduction'),
            'incomplete_address_deduction' => __('Incomplete address deduction'),
            'recent_duplicate_order_deduction' => __('Recent duplicate order deduction'),
            'repeated_cancellation_deduction' => __('Repeated cancellation deduction'),
            'blacklist_match_deduction' => __('Blacklist match deduction'),
            'external_fraud_low_ratio_threshold' => __('External courier success ratio review threshold (%)'),
        ];
    }
}
