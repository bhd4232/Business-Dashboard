<?php

namespace Tests\Feature;

use App\Filament\Resources\FormLeads\FormLeadResource;
use App\Filament\Resources\FormLeads\Pages\ListFormLeads;
use App\Filament\Resources\FormLeads\Pages\TrashedFormLeads;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\FormLead;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\FormLeadService;
use App\Support\BanglaDigits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Unfinished website forms (Noor Solar move, step 1b): `POST /api/v1/storefront/form-captures`, the conversion by a
 * quotation request or a registration, the `crm:process-form-leads` command, CRM → Unfinished forms (status, convert to
 * lead, Trash) and who may do what. The rules are the Noor Solar website's own (`src/lib/form-leads.ts`).
 */
class FormLeadsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $this->admin->defaultCompany();
        $this->apiToken = $this->openSite($this->company);
        app(CompanyContext::class)->set($this->company);
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    // ------------------------------------------------------------ the API

    public function test_it_needs_the_company_key(): void
    {
        $this->postJson('/api/v1/storefront/form-captures', $this->payload())->assertStatus(401);

        $this->assertSame(0, FormLead::query()->withoutGlobalScopes()->count());
    }

    public function test_a_capture_is_stored_with_one_phone_spelling_and_a_lower_case_email(): void
    {
        $product = Product::query()->create([
            'name' => 'Jinko 620W Panel', 'sku' => 'JK620', 'slug' => 'jinko-620w', 'price' => 500, 'sale_price' => 500,
            'cost_price' => 300, 'stock' => 5, 'unit' => 'pcs', 'weight_kg' => 1, 'reorder_level' => 1, 'vat_rate' => 0,
            'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);

        $this->capture($this->payload([
            'phone' => '+880 1712-345678',
            'email' => ' Rahim@Example.TEST ',
            'name' => 'Rahim',
            'location' => 'Gazipur',
            'product_slug' => 'jinko-620w',
            'page_path' => '/en/products/jinko-620w',
            'locale' => 'en',
            'utm_source' => 'facebook',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'winter',
            'user_agent' => 'Mozilla/5.0',
            'client_ip' => '203.0.113.7',
        ]))->assertNoContent();

        $row = FormLead::query()->sole();
        $this->assertSame($this->company->getKey(), $row->company_id);
        $this->assertSame('01712345678', $row->phone);
        $this->assertSame('rahim@example.test', $row->email);
        $this->assertSame($product->getKey(), $row->product_id);
        $this->assertSame('Jinko 620W Panel', $row->product_name, 'the product\'s own name when the website sent none');
        $this->assertSame('/en/products/jinko-620w', $row->page_path);
        $this->assertSame(['facebook', 'cpc', 'winter'], [$row->utm_source, $row->utm_medium, $row->utm_campaign]);
        $this->assertSame(FormLead::STATUS_CAPTURED, $row->status);
        $this->assertSame(32, strlen((string) $row->ip_hash));
        $this->assertStringNotContainsString('203.0.113.7', (string) $row->ip_hash);
    }

    public function test_a_honeypot_a_bad_key_an_unknown_form_or_no_contact_is_ignored_with_204(): void
    {
        $this->capture($this->payload(['website' => 'http://spam.test']))->assertNoContent();
        $this->capture($this->payload(['capture_key' => 'short']))->assertNoContent();
        $this->capture($this->payload(['capture_key' => 'bad key with spaces!']))->assertNoContent();
        $this->capture($this->payload(['form_id' => 'password']))->assertNoContent();
        $this->capture($this->payload(['phone' => '', 'email' => 'not-an-address']))->assertNoContent();
        $this->capture(['capture_key' => ['array'], 'form_id' => 'quote', 'phone' => ['01712345678']])->assertNoContent();

        $this->assertSame(0, FormLead::query()->count());
    }

    public function test_the_same_tab_and_form_keep_one_row_up_to_date(): void
    {
        $this->travel(-10)->minutes();
        $this->capture($this->payload(['phone' => '01712345678']));
        $this->travelBack();

        $this->capture($this->payload(['phone' => '', 'email' => 'rahim@example.test', 'name' => 'Rahim']))->assertNoContent();
        // The same tab on another form is another row.
        $this->capture($this->payload(['form_id' => 'contact']))->assertNoContent();

        $this->assertSame(2, FormLead::query()->count());
        $row = FormLead::query()->where('form_id', 'quote')->sole();
        $this->assertSame('01712345678', $row->phone, 'an empty field never wipes what was typed before');
        $this->assertSame('rahim@example.test', $row->email);
        $this->assertSame('Rahim', $row->name);
        $this->assertTrue($row->updated_at->gt(now()->subMinute()), 'the 15 minutes start again');
    }

    public function test_a_row_staff_handled_or_moved_to_trash_is_not_reopened(): void
    {
        $this->capture($this->payload());
        $handled = FormLead::query()->sole();
        $handled->update(['status' => FormLead::STATUS_DISMISSED]);

        $this->capture($this->payload(['name' => 'Changed']));
        $this->assertSame(FormLead::STATUS_DISMISSED, $handled->fresh()->status);
        $this->assertNull($handled->fresh()->name);

        $this->capture($this->payload(['capture_key' => 'tab-trashed-0001']));
        $trashed = FormLead::query()->where('capture_key', 'tab-trashed-0001')->sole();
        $trashed->delete();

        $this->capture($this->payload(['capture_key' => 'tab-trashed-0001', 'name' => 'Back']));
        $this->assertSoftDeleted($trashed);
        $this->assertSame(1, FormLead::query()->withTrashed()->where('capture_key', 'tab-trashed-0001')->count());
    }

    public function test_a_capture_that_arrives_after_the_quote_request_is_stored_as_converted(): void
    {
        $lead = Lead::query()->create(['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);

        $this->capture($this->payload(['phone' => '+880 1712-345678']))->assertNoContent();

        $row = FormLead::query()->sole();
        $this->assertSame(FormLead::STATUS_CONVERTED, $row->status);
        $this->assertSame($lead->getKey(), $row->lead_id);
    }

    public function test_one_visitor_cannot_flood_the_captures_but_others_still_can(): void
    {
        foreach (range(1, 30) as $i) {
            $this->capture($this->payload(['capture_key' => 'flood-tab-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'client_ip' => '203.0.113.9']))->assertNoContent();
        }

        $this->capture($this->payload(['capture_key' => 'flood-tab-9999', 'client_ip' => '203.0.113.9']))->assertStatus(429);
        $this->capture($this->payload(['capture_key' => 'other-visitor-1', 'client_ip' => '198.51.100.4']))->assertNoContent();
    }

    // ------------------------------------------------------------ converted by the real form

    public function test_a_quote_request_converts_the_rows_of_its_tab_and_of_the_same_phone_within_seven_days(): void
    {
        $this->capture($this->payload(['capture_key' => 'tab-of-request', 'phone' => '01811000001']));
        $this->capture($this->payload(['capture_key' => 'tab-same-phone', 'phone' => '01712345678']));
        $this->travel(-8)->days();
        $this->capture($this->payload(['capture_key' => 'tab-too-old-01', 'phone' => '01712345678']));
        $this->travelBack();
        $this->capture($this->payload(['capture_key' => 'tab-not-related', 'phone' => '01999999999']));

        $response = $this->postJson('/api/v1/storefront/quote-requests', [
            'name' => 'Rahim', 'phone' => '01712345678', 'capture_key' => 'tab-of-request',
        ], ['Authorization' => 'Bearer '.$this->apiToken])->assertCreated();
        app(CompanyContext::class)->set($this->company);

        $lead = Lead::query()->where('reference', $response->json('data.reference'))->sole();
        $statuses = FormLead::query()->pluck('status', 'capture_key')->all();
        $this->assertSame(FormLead::STATUS_CONVERTED, $statuses['tab-of-request']);
        $this->assertSame(FormLead::STATUS_CONVERTED, $statuses['tab-same-phone']);
        $this->assertSame(FormLead::STATUS_CAPTURED, $statuses['tab-too-old-01']);
        $this->assertSame(FormLead::STATUS_CAPTURED, $statuses['tab-not-related']);
        $this->assertSame($lead->getKey(), FormLead::query()->where('capture_key', 'tab-of-request')->value('lead_id'));
    }

    public function test_a_registration_converts_the_rows_of_its_tab(): void
    {
        $this->capture($this->payload(['capture_key' => 'tab-of-register', 'form_id' => 'register', 'email' => 'new@example.test', 'phone' => '']));

        $this->postJson('/api/v1/storefront/account/register', [
            'name' => 'New Buyer', 'phone' => '01755000111', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
            'capture_key' => 'tab-of-register',
        ], ['Authorization' => 'Bearer '.$this->apiToken])->assertCreated();
        app(CompanyContext::class)->set($this->company);

        $row = FormLead::query()->sole();
        $this->assertSame(FormLead::STATUS_CONVERTED, $row->status);
        $this->assertSame(Customer::query()->where('phone', '01755000111')->value('id'), $row->customer_id);
    }

    // ------------------------------------------------------------ the command

    public function test_a_form_untouched_for_fifteen_minutes_becomes_not_sent_and_staff_are_told_once(): void
    {
        $sales = $this->staff('sales_staff');

        $this->travel(-16)->minutes();
        $this->capture($this->payload(['name' => 'Karim', 'product_name' => '10kW inverter']));
        $this->travelBack();
        $this->capture($this->payload(['capture_key' => 'still-typing-01']));

        Artisan::call('crm:process-form-leads');
        Artisan::call('crm:process-form-leads');
        app(CompanyContext::class)->set($this->company);

        $old = FormLead::query()->where('capture_key', 'tab-0000-abcd')->sole();
        $this->assertSame(FormLead::STATUS_ABANDONED, $old->status);
        $this->assertFalse($old->known_customer);
        $this->assertNotNull($old->notified_at);
        $this->assertSame(FormLead::STATUS_CAPTURED, FormLead::query()->where('capture_key', 'still-typing-01')->value('status'));

        $alerts = $sales->notifications()->get()->filter(fn ($n): bool => ($n->data['alert_kind'] ?? null) === 'form_lead.abandoned');
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('Karim', (string) ($alerts->first()->data['title'] ?? ''));
    }

    public function test_staff_are_not_told_about_a_customer_or_lead_they_already_have(): void
    {
        $sales = $this->staff('sales_staff');
        Customer::query()->create(['name' => 'Known', 'phone' => '01712345678', 'opening_balance' => 0, 'is_active' => true]);

        $this->travel(-20)->minutes();
        $this->capture($this->payload(['phone' => '01712345678']));
        $this->travelBack();

        Artisan::call('crm:process-form-leads');
        app(CompanyContext::class)->set($this->company);

        $row = FormLead::query()->sole();
        $this->assertSame(FormLead::STATUS_ABANDONED, $row->status);
        $this->assertTrue($row->known_customer);
        $this->assertNull($row->notified_at);
        $this->assertSame(0, $sales->notifications()->get()->filter(fn ($n): bool => ($n->data['alert_kind'] ?? null) === 'form_lead.abandoned')->count());
    }

    public function test_forms_never_converted_are_removed_after_ninety_days_and_converted_ones_stay(): void
    {
        $this->travel(-91)->days();
        $this->capture($this->payload(['capture_key' => 'old-abandoned-1']));
        $this->capture($this->payload(['capture_key' => 'old-trashed-01']));
        $this->capture($this->payload(['capture_key' => 'old-converted-1']));
        $this->travelBack();
        FormLead::query()->where('capture_key', 'old-trashed-01')->sole()->delete();
        FormLead::query()->where('capture_key', 'old-converted-1')->update(['status' => FormLead::STATUS_CONVERTED]);
        $this->capture($this->payload(['capture_key' => 'new-captured-1']));

        Artisan::call('crm:process-form-leads');
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(['new-captured-1', 'old-converted-1'], FormLead::query()->withTrashed()->orderBy('capture_key')->pluck('capture_key')->all());
    }

    public function test_the_command_works_company_by_company(): void
    {
        $other = Company::query()->create([
            'name' => 'Other Co', 'slug' => 'other-co', 'invoice_prefix' => 'OTH', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        $otherToken = $this->openSite($other);
        $ourSales = $this->staff('sales_staff');
        $theirSales = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $theirSales->companies()->sync([$other->getKey() => ['role' => 'sales_staff', 'is_default' => true]]);
        // The same phone is a customer of ours only: the other company's staff are still told.
        Customer::query()->create(['name' => 'Ours', 'phone' => '01712345678', 'opening_balance' => 0, 'is_active' => true]);

        $this->travel(-20)->minutes();
        $this->capture($this->payload());
        $this->capture($this->payload(), $otherToken);
        $this->travelBack();

        Artisan::call('crm:process-form-leads');
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(1, FormLead::query()->count(), 'each company sees its own row only');
        $this->assertSame(2, FormLead::query()->withoutGlobalScopes()->where('status', FormLead::STATUS_ABANDONED)->count());
        $this->assertTrue(FormLead::query()->sole()->known_customer);
        $this->assertFalse(FormLead::query()->withoutGlobalScopes()->where('company_id', $other->getKey())->sole()->known_customer);
        $kind = fn ($n): bool => ($n->data['alert_kind'] ?? null) === 'form_lead.abandoned';
        $this->assertSame(0, $ourSales->notifications()->withoutGlobalScopes()->get()->filter($kind)->count());
        $this->assertSame(1, $theirSales->notifications()->withoutGlobalScopes()->get()->filter($kind)->count());
    }

    // ------------------------------------------------------------ the CRM screen

    public function test_convert_to_lead_makes_one_website_lead_with_the_visitors_details(): void
    {
        $this->capture($this->payload([
            'name' => 'Karim', 'phone' => '01811222333', 'email' => 'karim@example.test', 'location' => 'Bogura',
            'product_name' => '5kW On-grid Inverter', 'page_path' => '/bn/products/inverter',
            'utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'rooftop',
        ]));
        $row = FormLead::query()->sole();
        $row->update(['status' => FormLead::STATUS_ABANDONED, 'note' => 'Wants a site visit']);

        Livewire::actingAs($this->admin)
            ->test(ListFormLeads::class)
            ->callTableAction('convertToLead', $row)
            ->assertHasNoTableActionErrors();

        $lead = Lead::query()->sole();
        $this->assertSame('website', $lead->source);
        $this->assertSame('contacted', $lead->status);
        $this->assertStringStartsWith('Q-'.now()->format('Y').'-', (string) $lead->reference);
        $this->assertSame(['Karim', '01811222333', 'karim@example.test', 'Bogura'], [$lead->name, $lead->phone, $lead->email, $lead->location]);
        $this->assertSame('/bn/products/inverter', $lead->source_page);
        $this->assertSame(['google', 'cpc', 'rooftop'], [$lead->utm_source, $lead->utm_medium, $lead->utm_campaign]);
        $this->assertSame('Staff note: Wants a site visit', $lead->note);
        $this->assertSame($this->admin->getKey(), $lead->created_by);
        $this->assertSame([['5kW On-grid Inverter', 'As discussed']], $lead->items->map(fn ($item): array => [$item->name, $item->quantity])->all());
        $this->assertSame(1, LeadActivity::query()->where('lead_id', $lead->getKey())->count());

        $row->refresh();
        $this->assertSame(FormLead::STATUS_CONVERTED, $row->status);
        $this->assertSame($lead->getKey(), $row->lead_id);

        // Again: the same lead, nothing new.
        [$again, $made] = app(FormLeadService::class)->convertToLead($row, $this->admin);
        $this->assertFalse($made);
        $this->assertSame($lead->getKey(), $again->getKey());
        $this->assertSame(1, Lead::query()->count());
    }

    public function test_a_row_without_a_name_or_product_becomes_a_lead_named_website_visitor(): void
    {
        $this->capture($this->payload(['phone' => '', 'email' => 'only@example.test', 'form_id' => 'footer']));

        [$lead, $made] = app(FormLeadService::class)->convertToLead(FormLead::query()->sole(), $this->admin);

        $this->assertTrue($made);
        $this->assertSame('Website visitor', $lead->name);
        $this->assertSame('', $lead->phone);
        $this->assertSame('Created by staff from an unfinished Footer email.', $lead->note);
        $this->assertSame(0, $lead->items()->count());
    }

    public function test_staff_set_a_status_and_a_note_and_contacted_records_who(): void
    {
        $this->capture($this->payload());
        $row = FormLead::query()->sole();
        $row->update(['status' => FormLead::STATUS_ABANDONED]);
        $sales = $this->staff('sales_staff');

        Livewire::actingAs($sales)
            ->test(ListFormLeads::class)
            ->callTableAction('setStatus', $row, data: ['status' => FormLead::STATUS_CONTACTED, 'note' => 'Called, will send the BOQ'])
            ->assertHasNoTableActionErrors();

        $row->refresh();
        $this->assertSame(FormLead::STATUS_CONTACTED, $row->status);
        $this->assertSame('Called, will send the BOQ', $row->note);
        $this->assertSame($sales->getKey(), $row->contacted_by);
        $this->assertNotNull($row->contacted_at);
    }

    public function test_the_tabs_list_open_contacted_converted_dismissed_and_never_a_form_still_being_typed(): void
    {
        $rows = [];

        foreach ([FormLead::STATUS_CAPTURED, FormLead::STATUS_ABANDONED, FormLead::STATUS_CONTACTED, FormLead::STATUS_CONVERTED, FormLead::STATUS_DISMISSED, FormLead::STATUS_SPAM] as $i => $status) {
            $this->capture($this->payload(['capture_key' => 'tab-status-'.$i]));
            $rows[$status] = FormLead::query()->where('capture_key', 'tab-status-'.$i)->sole();
            $rows[$status]->update(['status' => $status]);
        }

        $page = Livewire::actingAs($this->admin)->test(ListFormLeads::class);
        $page->assertCanSeeTableRecords([$rows['abandoned'], $rows['contacted']])
            ->assertCanNotSeeTableRecords([$rows['captured'], $rows['converted'], $rows['dismissed'], $rows['spam']]);

        $page->set('activeTab', 'converted')->assertCanSeeTableRecords([$rows['converted']])->assertCanNotSeeTableRecords([$rows['abandoned']]);
        $page->set('activeTab', 'dismissed')->assertCanSeeTableRecords([$rows['dismissed']])->assertCanNotSeeTableRecords([$rows['spam']]);
        $page->set('activeTab', 'all')->assertCanSeeTableRecords([$rows['abandoned'], $rows['converted'], $rows['spam']])->assertCanNotSeeTableRecords([$rows['captured']]);
    }

    // ------------------------------------------------------------ what the list shows

    public function test_a_visitor_without_a_name_is_not_shown_twice_and_the_note_sits_under_the_status(): void
    {
        $this->capture($this->payload(['name' => null]));
        $row = FormLead::query()->sole();
        $row->update(['status' => FormLead::STATUS_CONTACTED, 'note' => 'Call after lunch', 'email' => null]);

        $this->assertSame($row->phone, $row->displayName());

        Livewire::actingAs($this->admin)
            ->test(ListFormLeads::class)
            ->assertTableColumnHasDescription('visitor', null, $row)
            ->assertTableColumnHasDescription('status', 'Call after lunch', $row)
            // The Lead column would only hold dashes here; it shows where a converted row can be.
            ->assertTableColumnHidden('lead.reference')
            ->set('activeTab', 'converted')
            ->assertTableColumnVisible('lead.reference')
            ->set('activeTab', 'all')
            ->assertTableColumnVisible('lead.reference');
    }

    public function test_the_trash_button_counts_in_the_admins_language(): void
    {
        $this->capture($this->payload());
        $row = FormLead::query()->sole();
        $row->update(['status' => FormLead::STATUS_ABANDONED]);
        $row->delete();
        app()->setLocale('bn');

        Livewire::actingAs($this->admin)
            ->test(ListFormLeads::class)
            ->assertActionHasLabel('trash', __('Trash (:count)', ['count' => BanglaDigits::localize('1')]));
    }

    // ------------------------------------------------------------ who may do what

    public function test_without_the_crm_delete_permission_there_is_no_delete_and_no_trash(): void
    {
        $this->capture($this->payload());
        $row = FormLead::query()->sole();
        $row->update(['status' => FormLead::STATUS_ABANDONED]);
        $sales = $this->staff('sales_staff');

        $this->actingAs($sales);
        $this->assertTrue(FormLeadResource::canViewAny());
        $this->assertFalse(FormLeadResource::canDeleteAny());
        $this->assertFalse(FormLeadResource::canRestoreAny());
        $this->assertFalse(TrashedFormLeads::canAccess());

        Livewire::actingAs($sales)
            ->test(ListFormLeads::class)
            ->assertTableActionHidden('delete', $row)
            ->assertActionHidden('trash');
        Livewire::actingAs($sales)->test(TrashedFormLeads::class)->assertForbidden();

        $this->assertNotSoftDeleted($row);
    }

    public function test_a_role_without_crm_view_cannot_open_the_list(): void
    {
        $this->actingAs($this->staff('inventory_staff'));

        $this->assertFalse(FormLeadResource::canViewAny());
    }

    public function test_the_delete_asks_for_the_name_and_the_row_goes_to_trash(): void
    {
        $this->capture($this->payload(['name' => 'Karim']));
        $row = FormLead::query()->sole();
        $row->update(['status' => FormLead::STATUS_ABANDONED]);

        Livewire::actingAs($this->admin)
            ->test(ListFormLeads::class)
            ->callTableAction('delete', $row, data: ['confirmation' => 'Karim'])
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted($row);
        $this->actingAs($this->admin);
        $this->assertTrue(TrashedFormLeads::canAccess());
    }

    // ------------------------------------------------------------ helpers

    /** @param  array<string, mixed>  $overrides */
    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'capture_key' => 'tab-0000-abcd',
            'form_id' => 'quote',
            'phone' => '01712345678',
        ], $overrides);
    }

    /** @param  array<string, mixed>  $data */
    protected function capture(array $data, ?string $token = null): TestResponse
    {
        $response = $this->postJson('/api/v1/storefront/form-captures', $data, ['Authorization' => 'Bearer '.($token ?? $this->apiToken)]);

        // The API clears its company when the call ends; the test goes on as the first company's admin.
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    protected function openSite(Company $company): string
    {
        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'customer_accounts_enabled' => true,
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return $token;
    }

    protected function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
