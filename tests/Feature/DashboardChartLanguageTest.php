<?php

namespace Tests\Feature;

use App\Filament\Widgets\SalesPurchaseTrend;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

class DashboardChartLanguageTest extends TestCase
{
    use RefreshDatabase;
    use InDefaultCompany;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app()->setLocale('en');

        parent::tearDown();
    }

    public function test_the_six_month_chart_labels_follow_the_admin_language(): void
    {
        Carbon::setTestNow('2026-12-14 10:00:00');

        app()->setLocale('en');
        $english = app(ReportService::class)->monthlySalesAndPurchases();

        $this->assertSame(
            ['Jul 2026', 'Aug 2026', 'Sep 2026', 'Oct 2026', 'Nov 2026', 'Dec 2026'],
            $english->pluck('label')->all(),
        );

        app()->setLocale('bn');
        $bangla = app(ReportService::class)->monthlySalesAndPurchases();

        $this->assertSame(
            ['জুলাই ২০২৬', 'আগস্ট ২০২৬', 'সেপ্টেম্বর ২০২৬', 'অক্টোবর ২০২৬', 'নভেম্বর ২০২৬', 'ডিসেম্বর ২০২৬'],
            $bangla->pluck('label')->all(),
        );

        // Only the printed label changes; the amounts and their order stay the same.
        $this->assertSame($english->pluck('sales')->all(), $bangla->pluck('sales')->all());
        $this->assertSame($english->pluck('purchases')->all(), $bangla->pluck('purchases')->all());
    }

    public function test_the_dashboard_chart_hands_bangla_months_to_the_chart(): void
    {
        Carbon::setTestNow('2026-12-14 10:00:00');
        app()->setLocale('bn');

        $widget = new SalesPurchaseTrend;
        $data = (new \ReflectionMethod($widget, 'getData'))->invoke($widget);

        $this->assertSame('জুলাই ২০২৬', $data['labels'][0]);
        $this->assertSame('ডিসেম্বর ২০২৬', $data['labels'][5]);
    }
}
