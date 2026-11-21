<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Taka amounts read in Bangla digits on the admin screens when the admin is in Bangla (owner request 2026-11-18),
 * while every calculation, export, document and message sent to someone else keeps working on English digits. The
 * figure is never changed: only the text printed for a person is converted.
 */
class BanglaAmountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_screen_amount_is_in_bangla_digits_with_bangladeshi_grouping_only_in_bangla(): void
    {
        app()->setLocale('bn');
        $this->assertSame('৳ ১২,৩৪,৫৬৭.৫', MoneyFormatter::screenCurrency(1234567.5));
        $this->assertSame('৳ ৫০০', MoneyFormatter::screenCurrency(500));
        $this->assertSame('৳ -১,২৩,৪৫৬.২৫', MoneyFormatter::screenCurrency(-123456.25));
        $this->assertSame('১,২৩,৪৫৬.০০', BanglaDigits::numberFormat(123456, 2));

        app()->setLocale('en');
        $this->assertSame('৳ 1,234,567.5', MoneyFormatter::screenCurrency(1234567.5));
        $this->assertSame('1,234.00', BanglaDigits::numberFormat(1234, 2));
    }

    public function test_the_plain_formatters_stay_latin_in_bangla_for_documents_and_messages(): void
    {
        app()->setLocale('bn');

        $this->assertSame('৳ 1,234,567.5', MoneyFormatter::currency(1234567.5));
        $this->assertSame('1,234.56', MoneyFormatter::number(1234.56));
    }

    public function test_the_numbers_behind_the_text_are_never_converted(): void
    {
        app()->setLocale('bn');
        $total = 1250.5 + 249.5;

        $this->assertSame(1500.0, $total);
        $this->assertSame('৳ ১,৫০০', MoneyFormatter::screenCurrency($total));
        $this->assertSame(1500.0, (float) str_replace(',', '', MoneyFormatter::number($total)), 'The plain text still parses back to the same number.');
    }

    public function test_stat_cards_and_count_badges_follow_the_admin_language(): void
    {
        app()->setLocale('bn');
        $this->assertSame('১২', Stat::make('Orders', 12)->getValue());
        $this->assertSame('৳ ১২,৩৪,৫৬৭', Stat::make('Sales', '৳ 1,234,567')->getValue());
        $this->assertSame('Pending', Stat::make('State', 'Pending')->getValue(), 'Text is left as it is.');
        $this->assertSame('১২', (new \App\Filament\Schemas\LocalizedTab('x'))->badge('12')->getBadge());
        $this->assertSame('SO-20261116-77', (new \App\Filament\Schemas\LocalizedTab('x'))->badge('SO-20261116-77')->getBadge(), 'An identifier is left as it is.');

        app()->setLocale('en');
        $this->assertSame(12, Stat::make('Orders', 12)->getValue());
    }

    public function test_an_order_page_shows_amounts_in_bangla_and_keeps_identifiers_latin(): void
    {
        $company = Company::defaultCompany();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        app(CompanyContext::class)->set($company);
        $customer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01712345678']);
        $order = Order::query()->create([
            'company_id' => $company->getKey(), 'customer_id' => $customer->getKey(), 'order_number' => 'SO-20261116-77', 'customer_name' => 'Rahim',
            'customer_phone' => '01712345678', 'order_date' => '2026-11-16', 'subtotal' => 12500, 'discount' => 0, 'vat' => 0, 'shipping_fee' => 0,
            'total_amount' => 12500, 'paid_amount' => 2500, 'due_amount' => 10000, 'status' => Order::STATUS_CONFIRMED, 'source' => Order::SOURCE_ADMIN,
        ]);
        $this->actingAs($user);

        $bangla = $this->withSession([SetAdminLocale::SESSION_KEY => 'bn'])->get('/admin/sales/orders/'.$order->getKey())->assertOk()->getContent();
        $this->assertStringContainsString('৳ ২,৫০০', $bangla, 'The paid amount is printed in Bangla digits.');
        $this->assertStringNotContainsString('2,500', $bangla);
        $this->assertStringContainsString('SO-20261116-77', $bangla);
        $this->assertStringContainsString('01712345678', $bangla);

        $english = $this->withSession([SetAdminLocale::SESSION_KEY => 'en'])->get('/admin/sales/orders/'.$order->getKey())->assertOk()->getContent();
        $this->assertStringContainsString('2,500', $english);
        $this->assertStringNotContainsString('২,৫০০', $english);
        $this->assertSame(2500.0, (float) $order->fresh()->paid_amount, 'The stored amount is untouched.');
    }
}
