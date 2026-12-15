<?php

namespace Tests\Feature;

use App\Filament\Widgets\BusinessOverview;
use App\Filament\Widgets\CourierHealthWidget;
use App\Filament\Widgets\CustomerRiskOverview;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BusinessOverviewLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_overview_uses_the_compact_responsive_card_layout(): void
    {
        $company = Company::query()->create([
            'name' => 'Dashboard Layout Company',
            'slug' => 'dashboard-layout-company',
            'invoice_prefix' => 'DLC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $widget = new class extends BusinessOverview
        {
            /** @return array<string, int> */
            public function layoutColumns(): array
            {
                return $this->getColumns();
            }

            /** @return array<Stat> */
            public function overviewStats(): array
            {
                return $this->getStats();
            }
        };

        $this->assertSame([
            'default' => 2,
            'lg' => 5,
            'xl' => 6,
        ], $widget->layoutColumns());

        foreach ($widget->overviewStats() as $stat) {
            $this->assertSame('zz-business-overview-stat', $stat->getExtraAttributes()['class'] ?? null);
        }

        $theme = file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertIsString($theme);

        // Every stat-overview card in the app (Business Overview included) is
        // compacted to one uniform size by the shared .fi-wi-stats-overview-stat
        // rule, with a further shrink on phones.
        $this->assertStringContainsString(".fi-wi-stats-overview-stat {\n    padding: 10px;", $theme);
        $this->assertStringContainsString(".fi-wi-stats-overview-stat .fi-wi-stats-overview-stat-value {\n    font-size: 20px;", $theme);
        $this->assertStringContainsString('@media (max-width: 640px) {', $theme);
        $this->assertStringContainsString(".fi-wi-stats-overview-stat .fi-wi-stats-overview-stat-value {\n        font-size: 16px;", $theme);

        // The per-widget class no longer sets its own size (it would block the
        // mobile shrink) but still drives the drilldown click affordance.
        $this->assertStringNotContainsString(".zz-business-overview-stat {\n    padding:", $theme);
        $this->assertStringContainsString('.zz-business-overview-stat[wire\\:click]', $theme);

        Livewire::test(BusinessOverview::class)
            ->assertSeeHtml('zz-business-overview-stat')
            ->assertSeeHtml('--cols-default: repeat(2, minmax(0, 1fr))')
            ->assertSeeHtml('--cols-lg: repeat(5, minmax(0, 1fr))')
            ->assertSeeHtml('--cols-xl: repeat(6, minmax(0, 1fr))');
    }

    public function test_dashboard_alert_tables_carry_the_phone_record_labels(): void
    {
        foreach ([
            'app/Filament/Widgets/LowStockProducts.php',
            'app/Filament/Widgets/CustomerDueNotifications.php',
            'app/Filament/Widgets/CustomerRiskAlerts.php',
        ] as $widget) {
            $source = file_get_contents(base_path($widget));

            $this->assertIsString($source);
            $this->assertStringContainsString("extraCellAttributes(['data-label'", $source, $widget);
        }

        $theme = file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertIsString($theme);
        $this->assertStringContainsString('@media (max-width: 1279.98px)', $theme);
        $this->assertStringContainsString('.zz-desk-page .fi-ta-row > td[data-label]::before', $theme);
        $this->assertStringContainsString('content: attr(data-label);', $theme);
    }

    public function test_dashboard_stat_cards_do_not_render_secondary_descriptions(): void
    {
        $company = Company::query()->create([
            'name' => 'Dashboard Stat Company',
            'slug' => 'dashboard-stat-company',
            'invoice_prefix' => 'DSC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $widgets = [
            new class extends BusinessOverview
            {
                public function statsForTest(): array
                {
                    return $this->getStats();
                }
            },
            new class extends CustomerRiskOverview
            {
                public function statsForTest(): array
                {
                    return $this->getStats();
                }
            },
            new class extends CourierHealthWidget
            {
                public function statsForTest(): array
                {
                    return $this->getStats();
                }
            },
        ];

        foreach ($widgets as $widget) {
            $stats = $widget->statsForTest();
            $this->assertNotEmpty($stats);

            foreach ($stats as $stat) {
                $this->assertNull($stat->getDescription());
                $this->assertNull($stat->getDescriptionIcon());
            }
        }
    }

    public function test_business_overview_money_values_omit_trailing_decimal_zeroes(): void
    {
        $widget = new class extends BusinessOverview
        {
            public function formatMoney(float|int|string $amount): string
            {
                return $this->money($amount);
            }
        };

        $this->assertSame('৳ 0', $widget->formatMoney(0));
        $this->assertSame('৳ 1,625,000', $widget->formatMoney(1625000));
        $this->assertSame('৳ 2,520.5', $widget->formatMoney(2520.50));
        $this->assertSame('৳ 2,520.25', $widget->formatMoney(2520.25));
    }
}
