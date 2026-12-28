<?php

namespace Tests\Feature;

use App\Filament\Pages\ToChase;
use App\Models\ChaseMark;
use App\Models\Company;
use App\Models\Lead;
use App\Models\StorefrontCartRecord;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\ToChaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** To chase pilot: tabs for where people stopped, one row button, the rest under ⋯. */
class ToChasePilotTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Chase Pilot Co',
            'slug' => 'chase-pilot-co',
            'invoice_prefix' => 'CPT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_a_removed_days_filter_counts_on_the_tabs_at_once(): void
    {
        $this->lead('01711000001', 'Today Buyer');
        $this->lead('01711000002', 'Older Buyer', daysAgo: 10);
        $all = fn (Testable $page): ?string => $page->instance()->getCachedTabs()['all']->getBadge();

        $page = Livewire::test(ToChase::class);
        $this->assertSame('1', $all($page));
        $this->assertSame('2', $all($page->filterTable('days', 14)));
        $this->assertSame('1', $all($page->removeTableFilters()));
    }

    private function lead(string $phone, string $name = 'Pilot Buyer', int $daysAgo = 0): void
    {
        $lead = Lead::query()->create([
            'name' => $name,
            'phone' => $phone,
            'status' => 'new',
            'source' => 'website',
            'interest' => 'Wholesale lamps',
        ]);
        $lead->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();
    }

    private function cart(string $phone, string $name = 'Cart Buyer'): void
    {
        StorefrontCartRecord::query()->create([
            'session_id' => 's-'.uniqid(), 'phone' => $phone, 'customer_name' => $name,
            'items' => [['quantity' => 3]], 'subtotal' => 4500,
            'status' => StorefrontCartRecord::STATUS_ACTIVE, 'last_activity_at' => now(),
        ]);
    }

    public function test_tabs_split_the_list_by_where_people_stopped(): void
    {
        $this->lead('01711000001', 'Lead Buyer');
        $this->cart('01511000002', 'Cart Buyer');

        Livewire::test(ToChase::class)
            ->assertOk()
            ->assertSee(['Lead Buyer', 'Cart Buyer'])
            ->assertSeeHtml('zz-chase-card')
            ->set('activeTab', 'cart')
            ->assertSee('Cart Buyer')
            ->assertDontSee('Lead Buyer')
            ->set('activeTab', 'lead')
            ->assertSee('Lead Buyer')
            ->assertDontSee('Cart Buyer')
            ->set('activeTab', 'checkout')
            ->assertSee('Nobody to chase right now.')
            ->set('activeTab', 'contacted')
            ->assertSee('Nobody is marked as contacted.');
    }

    public function test_a_contacted_person_moves_to_the_contacted_tab_and_back(): void
    {
        $this->lead('01711000001', 'Lead Buyer');

        Livewire::test(ToChase::class)
            ->assertTableActionVisible('contacted', '8801711000001')
            ->assertTableActionHidden('undo', '8801711000001')
            ->callTableAction('contacted', '8801711000001')
            ->assertDontSee('Lead Buyer')
            ->set('activeTab', 'contacted')
            ->assertSee('Lead Buyer')
            ->assertTableActionHidden('contacted', '8801711000001')
            ->callTableAction('undo', '8801711000001')
            ->assertDontSee('Lead Buyer');

        $this->assertSame(0, ChaseMark::query()->count());
    }

    public function test_the_row_has_one_button_and_keeps_call_and_mark_in_the_menu(): void
    {
        $this->lead('01711000001');

        Livewire::test(ToChase::class)
            ->assertTableActionHasUrl('whatsapp', 'https://wa.me/8801711000001', '8801711000001')
            ->assertTableActionHasUrl('call', 'tel:+8801711000001', '8801711000001');
    }

    public function test_the_filter_widens_the_days_and_search_takes_bangla_digits(): void
    {
        $this->lead('01711000001', 'New Buyer');
        $this->lead('01811000002', 'Older Buyer', daysAgo: 10);

        Livewire::test(ToChase::class)
            ->assertSee('New Buyer')
            ->assertDontSee('Older Buyer')
            ->filterTable('days', 14)
            ->assertSee('Older Buyer')
            ->searchTable('০১৮১১')
            ->assertSee('Older Buyer')
            ->assertDontSee('New Buyer');
    }

    public function test_one_read_gives_every_list(): void
    {
        $this->lead('01711000001');
        $this->cart('01711000001');

        $views = app(ToChaseService::class)->views(7);

        $this->assertSame(['all', 'cart', 'checkout', 'lead', 'contacted'], array_keys($views));
        $this->assertSame(['cart', 'lead'], $views['all']->first()['sources']);
        $this->assertSame(['cart'], $views['cart']->first()['sources']);
        $this->assertSame(['lead'], $views['lead']->first()['sources']);
        $this->assertCount(0, $views['checkout']);
        $this->assertCount(0, $views['contacted']);
    }

    public function test_the_page_is_in_bangla_and_someone_who_may_only_view_cannot_mark(): void
    {
        $this->cart('01711000001');
        $this->app->setLocale('bn');

        Livewire::test(ToChase::class)
            ->assertSee(__('To chase'))
            ->assertSee(__('Where they stopped'))
            ->assertSee(__('What they wanted'))
            ->assertSee('৩ টি পণ্য · ৳ ৪,৫০০');

        $this->app->setLocale('en');
    }
}
