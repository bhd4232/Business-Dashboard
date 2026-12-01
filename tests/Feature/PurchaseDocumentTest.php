<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Support\NumberToWords;
use App\Services\PurchaseWorkflowService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Purchase module automation (v2.12.0): auto-generated, printable
 * Proforma Invoice (PI), Commercial Invoice (CI), and Packing List (PL)
 * documents built from the purchase's own data.
 */
class PurchaseDocumentTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    /**
     * SetCurrentCompany resolves the active company from session on every
     * request (see app/Http/Middleware/SetCurrentCompany.php) — it does not
     * see the in-process CompanyContext::set() a test makes before the HTTP
     * call, and a fresh user's own default company is the pre-seeded "Main
     * Company" from the companies migration, not this test's own company.
     * Attach the user to the purchase's own company and force the session
     * explicitly, matching InvoiceDesignTest's convention.
     */
    private function actingAsFor(User $user, Purchase $purchase): static
    {
        $user->companies()->syncWithoutDetaching([
            $purchase->company_id => ['role' => $user->role, 'is_default' => true],
        ]);

        return $this->actingAs($user)
            ->withSession([
                'current_company_id' => $purchase->company_id,
                'current_company_selection_explicit' => true,
            ]);
    }

    private function makePurchase(): Purchase
    {
        $company = Company::query()->create([
            'name' => 'Tasneem Knitting Industry',
            'slug' => 'tasneem-knitting',
            'invoice_prefix' => 'TKI',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'bin_number' => '006673859-0112',
            'irc_number' => '260326112298025',
        ]);
        app(CompanyContext::class)->set($company);

        $supplier = Supplier::query()->create([
            'name' => 'Ningbo Zhongrui',
            'company_name' => 'Ningbo Zhongrui Import and Export Co., Ltd.',
            'address' => '12/F Changchun Mansion, No.159 Lingqiao Road, Ningbo',
            'country' => 'China',
            'bank_name' => 'Bank of Ningbo',
            'bank_account_number' => '32012025000016105',
            'bank_swift_code' => 'BKNBCN2N',
        ]);

        $product = Product::query()->create([
            'name' => 'Air Fryer SC-880',
            'sku' => 'DOC-PI-001',
            'price' => 8,
            'sale_price' => 8,
            'stock' => 0,
            'hs_code' => '85166000',
        ]);

        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-06-26',
            'delivery_terms' => 'FOB Ningbo',
            'country_of_origin' => 'China',
            'port_of_loading' => 'Any Port From China',
            'port_of_discharge' => 'Chattogram, Bangladesh',
            'freight_usd' => 1200,
            'status' => 'draft',
        ]);

        PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => 800,
            'unit_cost' => 640,
            'fob_unit_price_usd' => 8,
            'net_weight_kg' => 7990,
            'gross_weight_kg' => 8410,
        ]);

        return $purchase->refresh();
    }

    public function test_pi_ci_and_pl_documents_stream_as_pdf(): void
    {
        $purchase = $this->makePurchase();

        foreach (['pi', 'ci', 'pl'] as $type) {
            Pdf::shouldReceive('loadView')
                ->once()
                ->with("purchases.documents.{$type}", Mockery::on(fn (array $data) => $data['purchase']->is($purchase)))
                ->andReturnSelf();
            // The PI and CI print on Letter and the Packing List on A4, like the supplier's own papers.
            Pdf::shouldReceive('setPaper')->once()->with(['pi' => 'letter', 'ci' => 'letter', 'pl' => 'a4'][$type])->andReturnSelf();
            Pdf::shouldReceive('stream')
                ->once()
                ->with("{$purchase->purchase_number}-{$type}.pdf")
                ->andReturn(response("PDF-{$type}"));

            $this->actingAsFor($this->admin(), $purchase)
                ->get(route('purchases.documents', ['purchase' => $purchase, 'type' => $type]))
                ->assertOk()
                ->assertSee("PDF-{$type}");
        }
    }

    public function test_invalid_document_type_is_not_found(): void
    {
        $purchase = $this->makePurchase();

        $this->actingAsFor($this->admin(), $purchase)
            ->get(route('purchases.documents', ['purchase' => $purchase, 'type' => 'invoice']))
            ->assertNotFound();
    }

    public function test_user_without_purchasing_permission_is_forbidden(): void
    {
        $purchase = $this->makePurchase();

        $user = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        $this->actingAsFor($user, $purchase)
            ->get(route('purchases.documents', ['purchase' => $purchase, 'type' => 'pi']))
            ->assertForbidden();
    }

    public function test_ensure_document_number_fills_blank_number_and_date_only_once(): void
    {
        $purchase = $this->makePurchase();
        $service = app(PurchaseWorkflowService::class);

        $this->assertNull($purchase->pi_number);

        $service->ensureDocumentNumber($purchase, 'pi');
        $purchase->refresh();

        $this->assertSame($purchase->purchase_number.'-PI', $purchase->pi_number);
        $this->assertNotNull($purchase->pi_date);

        $service->ensureDocumentNumber($purchase, 'pi');
        $this->assertSame($purchase->purchase_number.'-PI', $purchase->refresh()->pi_number);
    }

    public function test_ensure_document_number_does_not_overwrite_a_manually_entered_number(): void
    {
        $purchase = $this->makePurchase();
        $purchase->update(['pi_number' => 'MANUAL-PI-1', 'pi_date' => '2026-01-01']);

        app(PurchaseWorkflowService::class)->ensureDocumentNumber($purchase, 'pi');

        $this->assertSame('MANUAL-PI-1', $purchase->refresh()->pi_number);
        $this->assertSame('2026-01-01', $purchase->pi_date->toDateString());
    }

    public function test_purchase_computes_fob_cfr_totals_and_weights_for_documents(): void
    {
        $purchase = $this->makePurchase();

        $this->assertSame(6400.0, $purchase->fobTotalUsd());
        $this->assertSame(7600.0, $purchase->cfrTotalUsd());
        $this->assertSame(800, $purchase->totalQuantity());
        $this->assertSame(7990.0, $purchase->netWeightTotalKg());
        $this->assertSame(8410.0, $purchase->grossWeightTotalKg());
        $this->assertTrue($purchase->hasShippingDetailsForDocuments());
    }

    /**
     * The plain text of a rendered document (tags and entities removed, white space collapsed), so a test can look
     * for the wording of the printed paper without caring about the markup.
     */
    private function documentText(Purchase $purchase, string $type): string
    {
        $purchase->load(['company', 'supplier', 'items.product', 'lcFile']);

        $html = view("purchases.documents.{$type}", [
            'purchase' => $purchase,
            'company' => ['date_format' => 'd M Y'],
            'companyRecord' => $purchase->company,
            'supplier' => $purchase->supplier,
            'companySignaturePath' => null,
            'supplierSignaturePath' => null,
        ])->render();

        $html = str_replace(['</td>', '</th>', '<br>', '<br/>', '</div>'], ' ', $html);

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($html))));
    }

    public function test_documents_are_real_pdfs_on_the_paper_of_the_supplier_samples(): void
    {
        $purchase = $this->makePurchase();
        $user = $this->admin();

        foreach (['pi', 'ci', 'pl'] as $type) {
            $response = $this->actingAsFor($user, $purchase)
                ->get(route('purchases.documents', ['purchase' => $purchase, 'type' => $type]))
                ->assertOk();

            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_proforma_invoice_follows_the_supplier_sample_wording_and_figures(): void
    {
        $purchase = $this->makePurchase();
        $purchase->update(['pi_number' => 'CBMA-HK-11082026', 'pi_date' => '2026-08-11', 'payment_method_summary' => '100% LC at Sight']);

        $text = $this->documentText($purchase, 'pi');

        $this->assertStringContainsString('PROFORMA INVOICE', $text);
        $this->assertStringContainsString('PI NO.: CBMA-HK-11082026 DATE: 2026.08.11 PAYMENT: 100% LC AT SIGHT PRICE TERM: FOB NINGBO', $text);
        $this->assertStringContainsString('LOADING PORT-FROM ANY PORT FROM CHINA TO CHATTOGRAM, BANGLADESH capital machinery for 100% export textile industry', $text);
        $this->assertStringContainsString('TOTAL= 800', $text);
        // Items are FOB, the freight comes on top: the SAY line is the CFR amount, without a currency name.
        $this->assertStringContainsString('SAY USD$ : SEVEN THOUSAND SIX HUNDRED ONLY.', $text);
        $this->assertStringContainsString('TOTAL AMOUNT FOB, USD = 6400.00 FREIGHT CHARGE USD = 1200.00 TOTAL CFR CHATTOGRAM, BANGLADESH USD = 7600.00', $text);
        $this->assertStringContainsString('COUNTRY OF ORIGIN: CHINA SHIPMENT: ANY PORT FROM CHINA PARTIAL SHIPMENT ALLOWED,TRANS SHIPMENT ALLOWED.', $text);
        $this->assertStringContainsString('Declaration We declare that this invoice shows the actual price of the goods described', $text);
        $this->assertStringContainsString('ADVISING BANK NAME: Bank of Ningbo', $text);
        $this->assertStringContainsString('ACCOUNT NO: 32012025000016105', $text);
        $this->assertStringContainsString('AUTHORISED SIGNATURE', $text);
    }

    public function test_commercial_invoice_prints_country_once_and_closing_clauses_after_the_bank_details(): void
    {
        $purchase = $this->makePurchase();
        $purchase->update(['ci_number' => 'TKI-1010', 'ci_date' => '2026-07-08', 'lc_number' => '163026010117', 'lc_date' => '2026-06-29']);

        $text = $this->documentText($purchase, 'ci');

        $this->assertStringContainsString('COMMERCIAL INVOICE', $text);
        $this->assertStringContainsString('LC NO: 163026010117 DATE: 29 Jun 2026', $text);
        $this->assertStringContainsString('SAY USD$ : SEVEN THOUSAND SIX HUNDRED ONLY.', $text);
        $this->assertStringContainsString('TOTAL CFR CHATTOGRAM', $text);
        $this->assertStringNotContainsString('TOTAL CFR CHATTOGRAM, BANGLADESH', $text);
        $this->assertSame(1, substr_count($text, 'COUNTRY OF ORIGIN: CHINA'));
        $this->assertSame(1, substr_count($text, 'CERTIFICATE OF ORIGIN ISSUED BY THE COMPETENT AUTHORITY.'));
        $this->assertGreaterThan(
            strpos($text, 'BANK DETAIL'),
            strpos($text, '8. CERTIFICATE OF ORIGIN ISSUED BY THE COMPETENT AUTHORITY.'),
        );
    }

    public function test_packing_list_total_line_and_certification_follow_the_sample(): void
    {
        $purchase = $this->makePurchase();
        $purchase->update(['pi_number' => 'CBMA-HK-31082026', 'pi_date' => '2026-08-31']);
        $purchase->company->forceFill(['tin_number' => '626339507948'])->save();

        $text = $this->documentText($purchase->refresh(), 'pl');

        $this->assertStringContainsString('PACKING LIST', $text);
        $this->assertStringContainsString('TOTAL : 800 PCS & ALL ACCESSORIES', $text);
        $this->assertStringContainsString('IMPORTER IRC NO: 260326112298025, TIN NO:626339507948, BIN NO: 006673859-0112,', $text);
        $this->assertStringContainsString('NET WEIGHT OF MERCHANDISE 7990KGS AND GROSS WEIGHT OF MERCHANDISE 8410 KGS AND H.S CODE NO: 85166000', $text);
        $this->assertStringContainsString('TO BE OF CHINA ORIGIN', $text);
        $this->assertStringContainsString('PROFORMA INVOICE NO: CBMA-HK-31082026 DATE: 2026.08.31', $text);
    }

    public function test_a_blank_pl_total_suffix_prints_only_the_quantity(): void
    {
        $purchase = $this->makePurchase();
        app(CompanySettingsService::class)->savePurchaseDocuments(['pl_total_suffix' => ''], $purchase->company);

        $text = $this->documentText($purchase->refresh(), 'pl');

        $this->assertStringContainsString('TOTAL : 800 PCS', $text);
        $this->assertStringNotContainsString('ALL ACCESSORIES', $text);
    }

    public function test_never_edited_old_wording_gets_the_new_default_but_an_edited_text_is_kept(): void
    {
        $purchase = $this->makePurchase();
        $company = $purchase->company;
        $company->forceFill(['settings' => ['purchase_documents' => [
            'pi_payment_terms' => "1. 100% TT in advance.\n2. PI validity 30 days.",
            'ci_terms_conditions' => "1. DELIVERY TIME: IN 30 DAYS AFTER RECEIVING 100% CLEAN LC AT SIGHT.\n2. VALIDITY TIME: 45 DAYS.\n3. PARTIAL SHIPMENT: ALLOWED.\n4. PAYMENT: 100% IRREVOCABLE L/C AT SIGHT.\n5. CERTIFICATE OF ORIGIN ISSUED BY THE COMPETENT AUTHORITY.\n6. PRE-SHIPMENT INSPECTION FOR QUANTITY, QUALITY, DESCRIPTION, CLASSIFICATION AUDITED BY SGS/ITS/BV AND PRESENTING INSPECTION REPORT TO THE EFFECT THAT MACHINES HAVE 10 (TEN) YEARS ECONOMIC LIFE FROM THE DATE OF SHIPMENT.",
            'pl_certification_note' => 'OUR OWN WORDING {country_of_origin}',
        ]]])->save();

        $documents = app(CompanySettingsService::class)->purchaseDocuments($company->refresh());

        $this->assertSame(CompanySettingsService::PURCHASE_DOCUMENT_DEFAULTS['pi_payment_terms'], $documents['pi_payment_terms']);
        $this->assertSame(CompanySettingsService::PURCHASE_DOCUMENT_DEFAULTS['ci_terms_conditions'], $documents['ci_terms_conditions']);
        $this->assertSame('OUR OWN WORDING {country_of_origin}', $documents['pl_certification_note']);
        $this->assertStringContainsString('OUR OWN WORDING CHINA', $this->documentText($purchase->refresh(), 'pl'));
    }

    public function test_a_text_left_empty_in_company_settings_stays_empty(): void
    {
        $purchase = $this->makePurchase();
        $service = app(CompanySettingsService::class);

        $service->savePurchaseDocuments(['pi_end_use_declaration' => '', 'pi_declaration' => ''], $purchase->company);

        $documents = $service->purchaseDocuments($purchase->company->refresh());
        $this->assertSame('', $documents['pi_end_use_declaration']);
        $this->assertSame('', $documents['pi_declaration']);

        $text = $this->documentText($purchase->refresh(), 'pi');
        $this->assertStringNotContainsString('capital machinery', $text);
        $this->assertStringNotContainsString('Declaration', $text);
    }

    public function test_say_amount_line_is_in_capitals_without_a_currency_name(): void
    {
        $this->assertSame('TWENTY NINE THOUSAND EIGHT HUNDRED FIFTY ONLY.', NumberToWords::sayAmount(29850));
        $this->assertSame('TWENTY NINE THOUSAND NINE HUNDRED ONLY.', NumberToWords::sayAmount(29900));
        $this->assertSame('ONE THOUSAND AND FIFTY CENTS ONLY.', NumberToWords::sayAmount(1000.5));
    }
}
