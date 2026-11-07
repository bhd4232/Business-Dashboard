<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\InfoTip;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsInfoTips;
use Tests\TestCase;

/**
 * Owner answer 2026-11-07 (docs/info-icon-instructions-plan.md, phase 5.2): the intro
 * paragraphs of tabs and blocks (`Text::make()` / `Placeholder::content()`) move into an
 * ⓘ (`InfoTip::note()`), word for word. Status and empty-state messages stay visible.
 */
class TextBlocksInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'email templates' => ['/admin/settings/email-templates', [
                'Mailed to the customer when their order is placed and when it reaches a stage. A message you leave empty sends nothing, so write only the ones you want. Not sent for imported past orders, reseller store orders, or customers with no email address.',
                'The one-time codes and the reset link. Leave a message empty to send the built-in plain mail shown in grey. A message you write is sent in the branded layout; it must keep the code or the link.',
                'Make your own emails, for example an apology for a late parcel or a thank-you. Staff send one to an order\'s customer with the button "Email the customer" on the order.',
            ]],
            'sms templates' => ['/admin/settings/sms-templates', [
                'The one-time codes. BulkSMSBD accepts only its OTP format, so you can change only the brand name: Your {brand or company name} OTP is :code. Leave a message empty to send the built-in wording shown in grey.',
            ]],
            'integrations' => ['/admin/settings/integrations', [
                'Each AI-powered tool below can be pointed at its own provider/model — pick a fast cheap model for chat replies, a stronger one for ad strategy, a creative-writing one for landing pages, or the same provider everywhere.',
                'Save credentials here, then use "Sync WooCommerce" below to pull products.',
                'Lets an external company website sync products/stock, submit orders and inquiries, and read order status. See docs/api/website-integration.md for the full contract.',
                'One SMS gateway per site. It sends login OTP codes, password recovery codes, abandoned-cart reminders, and (from the company\'s main site) CRM and lead follow-up SMS.',
                'Connect the primary Pixel/Dataset, optional additional destinations, domain verification, and CAPI credentials.',
                'Choose when the deduplicated Purchase event is eligible for server delivery.',
            ]],
        ];
    }

    /**
     * @param  list<string>  $texts
     */
    #[DataProvider('screens')]
    public function test_the_intro_paragraphs_sit_in_an_information_icon(string $path, array $texts): void
    {
        $company = Company::query()->create([
            'name' => 'Shop Co', 'slug' => 'shop-co', 'domain' => 'shop-tip.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'SHP', 'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey()]);
        app(CompanyContext::class)->set($company);

        $html = $this->get($path)->assertOk()->getContent();

        foreach ($texts as $text) {
            $this->assertTextIsInInfoTip($html, $text);
        }
    }

    public function test_a_status_message_stays_visible_and_the_note_helper_has_no_text_of_its_own(): void
    {
        $this->assertStringContainsString('Sign-up works only through an invite link', file_get_contents(app_path('Filament/Investor/Pages/Auth/Register.php')));

        $this->assertNull(InfoTip::note(null)->getTooltip());
    }
}
