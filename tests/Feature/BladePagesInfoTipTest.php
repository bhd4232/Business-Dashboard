<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CourierProvider;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsInfoTips;
use Tests\TestCase;

/**
 * Phase 4g of docs/info-icon-instructions-plan.md: the instruction texts of the
 * admin's Blade pages (reports, dashboards, integrations) live in an ⓘ icon, not in a grey line.
 */
class BladePagesInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'AI inbox report' => ['/admin/crm/ai-inbox-report', []],
            'courier merchant dashboard' => ['/admin/courier/courier-merchant-dashboard', [
                'Click a card to see those bookings.',
            ]],
            'supplier report' => ['/admin/reports/supplier-report', []],
            'to chase' => ['/admin/crm/to-chase', [
                'Anyone who ordered after their last sign of interest is left out.',
            ]],
            'integrations' => ['/admin/settings/integrations', [
                'Courier Providers and Meta Ads each manage many providers/ad accounts of their own, so they keep their full dedicated pages — this just shows whether at least one is connected.',
            ]],
            'release notes' => ['/admin/settings/release-notes', []],
            'SMS dashboard' => ['/admin/settings/sms-dashboard', [
                'Counts come from this system\'s SMS log. "Sent" means the gateway accepted the message; BulkSMSBD does not report whether the phone received it.',
            ]],
            'Amazon SES' => ['/admin/crm/amazon-ses', []],
        ];
    }

    /**
     * @param  list<string>  $texts
     */
    #[DataProvider('screens')]
    public function test_the_instruction_texts_sit_in_an_information_icon(string $path, array $texts): void
    {
        $company = Company::query()->create([
            'name' => 'Shop Co', 'slug' => 'shop-co', 'domain' => 'shop-tip.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'SHP', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();

        // The dashboard's status cards (and their ⓘ) only render once the
        // company has a courier provider; without one the page is a setup
        // notice. Give this screen the provider its instruction belongs to.
        if ($path === '/admin/courier/courier-merchant-dashboard') {
            CourierProvider::query()->create([
                'company_id' => $company->getKey(),
                'name' => 'Manual Courier',
                'slug' => 'manual-courier',
                'driver' => CourierProvider::DRIVER_MANUAL,
                'credentials' => [],
                'settings' => [],
                'is_active' => true,
            ]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey()]);
        app(CompanyContext::class)->set($company);

        $html = $this->get($path)->assertOk()->getContent();

        foreach ($texts as $text) {
            $this->assertTextIsInInfoTip($html, $text);
        }
    }
}
