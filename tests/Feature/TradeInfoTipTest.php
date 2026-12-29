<?php

namespace Tests\Feature;

use App\Http\Middleware\SetTradePortalLocale;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 1 of docs/info-icon-instructions-plan.md: the Trade portal's
 * instruction texts live in an ⓘ icon, not in a grey line under the field.
 */
class TradeInfoTipTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function screens(): array
    {
        return [
            'business profile' => ['/trade/business-profile', [
                'As written on the trade licence and the import papers.',
                'Printed on the letterhead and the Delivery Challan.',
                'PI, Commercial Invoice, Packing List and the other LC papers.',
                'Leave empty when it is the same as the BIN for import papers.',
                'The banks your papers name: the LC opening bank, the account for customer payments.',
                'For example your disclaimer and assurance lines, in Bangla and English, as on your pad.',
                'A picture of the top of your pad. Printed at the top of the Delivery Challan and the papers.',
            ]],
            'cash book' => ['/trade/cash-book', []],
            'balance sheet' => ['/trade/balance-sheet', [
                'What the business has, less what it owes. Bank loans and the LC margin are not in the system yet.',
            ]],
            'old data' => ['/trade/import', [
                'Columns: name, phone, address, opening_balance (the money they still owe from the old books). A buyer with the same phone is updated, not added twice.',
                'Columns: name, unit, sale_price, cost_price, stock (how many are on the shelf now), reorder_level. The same item name brought in again is updated.',
            ]],
            'stock ledger report' => ['/trade/report?type=stock_ledger', [
                'Value = closing quantity × buying price (the landed cost once applied). Stock moves are counted on the day they were entered in the system.',
            ]],
            'new challan' => ['/trade/challans/create', [
                'The next number of your pad. Change it if your pad is at another number.',
                'Leave empty for a new buyer and write the name below.',
                'One line for each thing written on the challan.',
                'Cash box or bank account, so the money shows in the cash book.',
            ]],
            'new goods in' => ['/trade/goods-in/create', [
                'On: the stock goes up now. Off: it goes up when you press',
            ]],
            'new LC file' => ['/trade/lc-files/create', [
                'Enter the PI as a purchase in Goods in first: supplier, items and quantity.',
                'FOB + freight, as on the PI (CFR).',
                'As the papers write it, with brand and model.',
                'Adds ',
                'Printed at the top of the papers the supplier issues (certificate, packing list, shipment advice).',
                'Weights are for this shipment only.',
            ]],
            'new money account' => ['/trade/accounts/create', [
                'For a new account: the money in it today. Everything after is added by the cash book.',
            ]],
        ];
    }

    /**
     * @param  list<string>  $texts
     */
    #[DataProvider('screens')]
    public function test_the_instruction_texts_sit_in_an_information_icon(string $url, array $texts): void
    {
        $company = Company::query()->create([
            'name' => 'Trade Co',
            'slug' => 'trade-co',
            'invoice_prefix' => 'TR1',
            'is_active' => true,
            'trade_portal_enabled' => true,
        ]);
        $owner = User::factory()->create(['role' => 'trade_owner', 'is_active' => true]);
        $owner->companies()->attach($company->getKey(), ['role' => 'trade_owner', 'is_default' => true]);

        $html = $this->actingAs($owner)
            ->withSession([SetTradePortalLocale::SESSION_KEY => 'en'])
            ->get($url)
            ->assertOk()
            ->getContent();

        foreach ($texts as $text) {
            $this->assertMatchesRegularExpression(
                '/x-tooltip="\{\s*content: \''.preg_quote(e($text), '/').'/',
                $html,
                "The text is not inside an ⓘ tooltip: {$text}",
            );
            $this->assertDoesNotMatchRegularExpression(
                '/<(?!span class="fi-sr-only")[^>]*>\s*'.preg_quote(e($text), '/').'/',
                $html,
                "The text is still printed as a visible line: {$text}",
            );
        }
    }
}
