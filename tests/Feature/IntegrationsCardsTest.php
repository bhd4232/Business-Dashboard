<?php

namespace Tests\Feature;

use App\Filament\Pages\Integrations;
use App\Models\StorefrontSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InDefaultCompany;
use Tests\TestCase;

/**
 * Integrations is one card per service (approved mockup, 2026-12-26); a card opens that service's settings.
 */
class IntegrationsCardsTest extends TestCase
{
    use InDefaultCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_the_page_opens_on_the_cards_with_nothing_to_save(): void
    {
        $page = Livewire::test(Integrations::class)
            ->assertSet('service', null)
            ->assertSee('is-cards', false)
            ->assertSee('service=sms', false)
            ->assertActionHidden('saveChanges')
            ->instance();

        $this->assertSame(['ai', 'woocommerce', 'website-api', 'payment', 'sms', 'email', 'meta'], array_column($page->serviceCards(), 'key'));
        $this->assertSame([false], array_values(array_unique(array_column($page->serviceCards(), 'on'))));
    }

    public function test_a_card_opens_its_service_and_the_save_button(): void
    {
        Livewire::withQueryParams(['service' => 'sms'])
            ->test(Integrations::class)
            ->assertSet('service', 'sms')
            ->assertSee('is-service', false)
            ->assertDontSee('service=email', false)
            ->assertActionVisible('saveChanges');
    }

    public function test_an_unknown_service_shows_the_cards(): void
    {
        Livewire::withQueryParams(['service' => 'nothing'])
            ->test(Integrations::class)
            ->assertSet('service', null);
    }

    public function test_a_service_that_is_switched_on_says_so(): void
    {
        Livewire::withQueryParams(['service' => 'payment'])
            ->test(Integrations::class)
            ->fillForm(['online_payment_enabled' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(StorefrontSetting::query()->sole()->online_payment_enabled);

        $cards = array_column(Livewire::test(Integrations::class)->instance()->serviceCards(), 'on', 'key');

        $this->assertTrue($cards['payment']);
        $this->assertFalse($cards['sms']);
    }
}
