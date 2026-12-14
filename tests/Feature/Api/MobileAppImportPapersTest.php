<?php

namespace Tests\Feature\Api;

use App\Ims\Warehouse\BankCopyCheck;
use App\Models\Company;
use App\Models\MobileAppToken;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Smalot\PdfParser\Parser;
use Tests\TestCase;
use ZipArchive;

/**
 * The import's papers (owner 2026-12-13): the PI's USD prices and HS codes from the app, the PI
 * and the bank request letter (LC or TT, NCC / Al-Arafah / any bank) as PDF and Word, and the
 * guard that accepts the bank's LC / TT copy only when it reads like one and names this import.
 */
class MobileAppImportPapersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_the_app_saves_the_pi_details_and_the_pi_comes_as_pdf_and_word(): void
    {
        [$company, $purchase, $h] = $this->import();
        $base = "/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}";
        $item = $purchase->items->first();

        $this->postJson("{$base}/pi-details", [
            'pi_number' => 'CBMA-HK-12122026',
            'pi_date' => '2026-12-12',
            'country_of_origin' => 'China',
            'items' => [['id' => $item->id, 'fob_unit_price_usd' => 5441, 'hs_code' => '73219000']],
        ], $this->bearer($this->tokenFor($this->staffOf($company, 'inventory_staff'))))->assertStatus(403);

        $this->postJson("{$base}/pi-details", [
            'pi_number' => 'CBMA-HK-12122026',
            'pi_date' => '2026-12-12',
            'country_of_origin' => 'China',
            'items' => [['id' => $item->id, 'fob_unit_price_usd' => 5441, 'hs_code' => '73219000']],
        ], $h)->assertOk()
            ->assertJsonPath('pi_number', 'CBMA-HK-12122026')
            ->assertJsonPath('pi_total_usd', '16323.00')
            ->assertJsonPath('items.0.hs_code', '73219000')
            ->assertJsonPath('email_drafts.pi.subject', 'Proforma Invoice CBMA-HK-12122026 - CBMA HK LIMITED');

        $pdf = $this->get("{$base}/documents/pi", $h)->assertOk();
        $this->assertStringContainsString('16,323', $this->pdfText($pdf->getContent()));

        $docx = $this->get("{$base}/documents/pi?format=docx", $h)->assertOk();
        $this->assertStringContainsString('wordprocessingml', (string) $docx->headers->get('Content-Type'));
        $xml = $this->docxText($docx->getContent());
        $this->assertStringContainsString('CBMA-HK-12122026', $xml);
        $this->assertStringContainsString('73219000', $xml);
    }

    public function test_the_bank_letter_is_made_for_lc_or_tt_with_the_chosen_bank_in_pdf_and_word(): void
    {
        [$company, $purchase, $h] = $this->import(priced: true);
        $base = "/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}";

        $this->getJson($base, $h)->assertOk()
            ->assertJsonPath('bank_letter.ready', true)
            ->assertJsonPath('bank_letter.banks.0.key', 'ncc')
            ->assertJsonPath('bank_letter.banks.1.name', 'Al-Arafah Islami Bank Ltd')
            ->assertJsonPath('bank_letter.defaults.hs_codes', '73219000');

        $lc = [
            'route' => 'lc', 'bank' => 'al_arafah', 'bank_name' => 'Al-Arafah Islami Bank Ltd',
            'bank_address' => "New Elephant Road Br.\nDhaka.", 'letter_date' => '2026-12-13', 'margin_percent' => 30,
            'account_name' => 'Tasneem Knitting Industry', 'account_number' => '0161020028833',
            'hs_codes' => '73219000, 95030090',
        ];

        // LC needs the margin.
        $this->postJson("{$base}/bank-letter", [...$lc, 'margin_percent' => null], $h)->assertStatus(422);

        $text = $this->pdfText($this->post("{$base}/bank-letter", $lc, $h)->assertOk()->getContent());
        $this->assertStringContainsString('Request for Opening Letter of Credit', $text);
        $this->assertStringContainsString('USD 16,323 with 30% Margin', $text);
        $this->assertStringContainsString('New Elephant Road', $text);
        $this->assertStringContainsString('0161020028833', $text);
        $this->assertStringContainsString('US Dollars Sixteen Thousand Three Hundred Twenty Three Only', $this->docxText($this->post("{$base}/bank-letter", [...$lc, 'format' => 'docx'], $h)->assertOk()->getContent()));

        // Only NCC and Al-Arafah; no other bank.
        $this->postJson("{$base}/bank-letter", [...$lc, 'bank' => 'custom', 'bank_name' => 'Sample Bank PLC'], $h)->assertStatus(422);
        $this->getJson($base, $h)->assertOk()->assertJsonCount(2, 'bank_letter.banks');

        // TT to NCC with a branch typed by hand, as Word. The bank's name cannot be changed.
        $tt = [...$lc, 'route' => 'tt', 'bank' => 'ncc', 'bank_name' => 'Sample Bank PLC', 'bank_address' => "Motijheel Br.\nDhaka.", 'goods' => 'Stove Parts/Various items', 'format' => 'docx', 'remember' => false];
        $res = $this->post("{$base}/bank-letter", $tt, $h)->assertOk();
        $xml = $this->docxText($res->getContent());
        $this->assertStringContainsString('Request for Processing TT Payment', $xml);
        $this->assertStringContainsString('NCC Bank Ltd', $xml);
        $this->assertStringNotContainsString('Sample Bank PLC', $xml);
        $this->assertStringContainsString('Motijheel Br.', $xml);
        $this->assertStringContainsString('Usd 16323.00', $xml);
        $this->assertStringContainsString('Stove Parts/Various items', $xml);
        $this->assertSame('ncc', $purchase->fresh()->bank_letter['bank']);
        $this->assertFalse($purchase->fresh()->bank_letter['remember']);

        // Without "Remember" the NCC branch is not offered on the next import.
        [, $next] = $this->import(priced: true, company: $company);
        $nextUrl = "/api/v1/app/office/warehouse/imports/{$company->id}/{$next->id}";
        $this->getJson($nextUrl, $h)->assertOk()
            ->assertJsonPath('bank_letter.banks.0.address', '')
            ->assertJsonPath('bank_letter.banks.0.remembered', false);

        // With "Remember" ticked it is, and so is the Al-Arafah letter's account and margin.
        $this->post("{$base}/bank-letter", [...$tt, 'remember' => true], $h)->assertOk();
        $this->postJson("{$base}/bank-letter", $lc, $h)->assertOk();
        $this->getJson($nextUrl, $h)->assertOk()
            ->assertJsonPath('bank_letter.banks.1.account_number', '0161020028833')
            ->assertJsonPath('bank_letter.banks.1.margin_percent', '30');
    }

    public function test_no_letter_without_usd_prices(): void
    {
        [$company, $purchase, $h] = $this->import();

        $this->getJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}", $h)->assertOk()
            ->assertJsonPath('bank_letter.ready', false);
        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/bank-letter", [
            'route' => 'tt', 'bank' => 'ncc', 'bank_name' => 'NCC Bank Ltd',
        ], $h)->assertStatus(422);
    }

    public function test_the_bank_copy_must_read_like_one_and_name_this_import(): void
    {
        [$company, $purchase, $h] = $this->import(priced: true);
        $url = "/api/v1/app/office/warehouse/imports/{$company->id}/{$purchase->id}/attachments";
        $upload = fn (string $name, string $bytes, string $kind) => $this->post($url, ['file' => UploadedFile::fake()->createWithContent($name, $bytes), 'kind' => $kind], $h);

        // Any picture is refused while Smart Scan is not set up (it cannot be read).
        $upload('photo.jpg', $this->jpeg(), 'tt_copy')->assertStatus(422);
        // A PDF that is no TT copy.
        $upload('menu.pdf', $this->pdf('Lunch menu CBMA HK LIMITED'), 'tt_copy')->assertStatus(422);
        // A swift copy of another import (other supplier, other PI, other amount).
        $upload('other.pdf', $this->pdf('SWIFTNet pacs.008 Creditor Name: SHENZHEN TOOLS PI: XY-1 InterbankSettlementAmount: 900.00'), 'tt_copy')
            ->assertStatus(422)->assertJsonPath('error', 'refused');
        // A TT copy is not an LC copy.
        $upload('swift.pdf', $this->pdf('SWIFTNet pacs.008 Creditor CBMA HK LIMITED'), 'lc_copy')->assertStatus(422);

        // The right one (as the owner's sample swift advice reads): accepted, with what matched.
        $upload('swift.pdf', $this->pdf('SWIFTNet pacs.008.001.08 UETR InterbankSettlementAmount: 16323.00 #16323,00# Creditor Name: CBMA HK LIMITED PI: CBMA-HK-12122026'), 'tt_copy')
            ->assertCreated()
            ->assertJsonPath('checked.0', 'supplier CBMA HK LIMITED')
            ->assertJsonPath('checked.1', 'PI CBMA-HK-12122026')
            ->assertJsonPath('checked.2', 'USD 16,323.00');

        // Factory documents are not checked.
        $upload('factory.jpg', $this->jpeg(), 'factory_documents')->assertCreated();
    }

    public function test_amounts_are_found_however_the_bank_writes_them(): void
    {
        $check = app(BankCopyCheck::class);

        foreach (['USD 16,323.00', 'Usd 16323.00', '#16323,00#', '16.323,00', 'amount 16323'] as $text) {
            $this->assertTrue($check->hasAmount($text, 16323.0), $text);
        }
        $this->assertFalse($check->hasAmount('900.00 USD', 16323.0));
    }

    public function test_dates_and_pi_fields_come_with_a_new_purchase(): void
    {
        $company = $this->company();
        $owner = $this->staffOf($company, 'super_admin');
        [$supplier, $product, $warehouse] = $this->basics($company);

        $this->postJson("/api/v1/app/office/warehouse/imports/{$company->id}", [
            'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'purchase_date' => '2026-12-12',
            'status' => Purchase::STATUS_CHINA_PURCHASED, 'pi_number' => 'CBMA-HK-1', 'freight_usd' => 23,
            'items' => [['product_id' => $product->id, 'quantity' => 3, 'unit_cost' => 600000, 'fob_unit_price_usd' => 5000, 'hs_code' => '8447']],
        ], $this->bearer($this->tokenFor($owner)))->assertCreated()
            ->assertJsonPath('pi_number', 'CBMA-HK-1')
            ->assertJsonPath('pi_date', '2026-12-12')
            ->assertJsonPath('pi_total_usd', '15023.00')
            ->assertJsonPath('items.0.hs_code', '8447');
    }

    // ------------------------------------------------------------------ Fixtures

    /** @return array{0: Company, 1: Purchase, 2: array<string, string>} */
    private function import(bool $priced = false, ?Company $company = null): array
    {
        $company ??= $this->company();
        $owner = $this->staffOf($company, 'super_admin');
        [$supplier, $product, $warehouse] = $this->basics($company);

        $purchase = app(CompanyContext::class)->within($company, function () use ($company, $supplier, $product, $warehouse, $priced): Purchase {
            $purchase = Purchase::query()->create([
                'company_id' => $company->id, 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
                'purchase_date' => '2026-12-12', 'status' => Purchase::STATUS_CHINA_PURCHASED,
                'pi_number' => $priced ? 'CBMA-HK-12122026' : null, 'pi_date' => $priced ? '2026-12-12' : null,
            ]);
            PurchaseItem::query()->create([
                'company_id' => $company->id, 'purchase_id' => $purchase->id, 'product_id' => $product->id,
                'quantity' => 3, 'unit_cost' => 100, 'subtotal' => 300,
                'fob_unit_price_usd' => $priced ? 5441 : null, 'hs_code' => $priced ? '73219000' : null,
            ]);

            return $purchase->fresh('items');
        });

        return [$company, $purchase, $this->bearer($this->tokenFor($owner))];
    }

    /** @return array{0: Supplier, 1: Product, 2: Warehouse} */
    private function basics(Company $company): array
    {
        return app(CompanyContext::class)->within($company, function () use ($company): array {
            $warehouse = Warehouse::query()->firstOrCreate(['company_id' => $company->id, 'code' => 'MAIN'], ['name' => 'Main', 'is_active' => true, 'is_default' => true]);
            $supplier = Supplier::query()->firstOrCreate(['company_id' => $company->id, 'name' => 'CBMA HK LIMITED'], ['is_active' => true, 'address' => 'Wan Chai, Hong Kong']);
            $product = Product::query()->firstOrCreate(['company_id' => $company->id, 'sku' => 'ST-'.$company->id], [
                'name' => 'Stove Parts', 'cost_price' => 100, 'price' => 200,
                'sale_price' => 200, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 0, 'vat_rate' => 0, 'status' => Product::STATUS_AVAILABLE, 'is_active' => true,
            ]);

            return [$supplier, $product, $warehouse];
        });
    }

    private function pdf(string $text): string
    {
        return Pdf::loadHTML('<p>'.e($text).'</p>')->output();
    }

    private function pdfText(string $bytes): string
    {
        return (string) preg_replace('/\s+/', ' ', (new Parser)->parseContent($bytes)->getText());
    }

    private function docxText(string $bytes): string
    {
        $file = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($file, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($file);

        return strip_tags($xml);
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function company(): Company
    {
        static $seq = 1;

        return Company::query()->create([
            'name' => 'Tasneem Knitting Industry',
            'slug' => 'tasneem-'.uniqid(),
            'invoice_prefix' => 'P'.($seq++),
            'currency' => 'BDT',
            'is_active' => true,
        ]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->attach($company->id, ['role' => $role, 'is_default' => true]);

        return $user;
    }

    private function tokenFor(User $user): string
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
