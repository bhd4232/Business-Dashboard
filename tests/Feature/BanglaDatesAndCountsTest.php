<?php

namespace Tests\Feature;

use App\Filament\Tables\Columns\LocalizedTextColumn;
use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\BanglaDigits;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dates, times and counts read in Bangla when the admin is switched to Bangla (owner request 2026-11-16).
 * Identifiers are the keys people search by (order and invoice numbers, SKUs, tracking IDs, phone numbers, record
 * IDs), so they stay in Latin digits.
 */
class BanglaDatesAndCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_hand_printed_date_follows_the_admin_language(): void
    {
        $date = Carbon::parse('2026-11-16 09:14:56');

        app()->setLocale('bn');
        Carbon::setLocale('bn');
        $this->assertSame('১৬ নভেম্বর ২০২৬', $date->localFormat('d F Y'));
        $this->assertSame('১৬ নভেম্বর ২০২৬, সকাল ০৯:১৪', $date->localFormat('d F Y, h:i A'));
        $this->assertSame('১৬ নভেম্বর ২০২৬', now()->setDate(2026, 11, 16)->localFormat('d F Y'), 'Laravel\'s own Carbon class has the macro too.');
        $this->assertSame('১৬ নভেম্বর ২০২৬', $date->localFormat('M j, Y'), 'Bangla writes the day first with the full month.');
        $this->assertSame('১৬ নভেম্বর ২০২৬, সকাল ০৯:১৪', $date->localFormat('d M Y, h:i A'));

        app()->setLocale('en');
        Carbon::setLocale('en');
        $this->assertSame('16 November 2026, 09:14 AM', $date->localFormat('d F Y, h:i A'));
        $this->assertSame('Nov 16, 2026', $date->localFormat('M j, Y'), 'English keeps the format as written.');
    }

    /** Owner request 2026-12-28: "রাত 10:06", never "10:06 রাত", and 10 in the morning is not "দুপুর". */
    public function test_the_part_of_the_day_comes_before_the_time(): void
    {
        app()->setLocale('bn');
        Carbon::setLocale('bn');

        foreach ([
            '00:06' => 'রাত ১২:০৬', '03:05' => 'রাত ০৩:০৫', '04:30' => 'ভোর ০৪:৩০', '06:00' => 'সকাল ০৬:০০',
            '10:06' => 'সকাল ১০:০৬', '11:59' => 'সকাল ১১:৫৯', '12:06' => 'দুপুর ১২:০৬', '14:30' => 'দুপুর ০২:৩০',
            '15:00' => 'বিকাল ০৩:০০', '17:06' => 'বিকাল ০৫:০৬', '18:30' => 'সন্ধ্যা ০৬:৩০', '20:00' => 'রাত ০৮:০০',
            '22:06' => 'রাত ১০:০৬',
        ] as $clock => $bangla) {
            $this->assertSame($bangla, Carbon::parse('2026-11-16 '.$clock)->localFormat('h:i A'), $clock);
        }

        // Text a screen already formatted (Filament columns) is put in the same order.
        $at = Carbon::parse('2026-11-16 22:06');
        $this->assertSame('16 Nov, রাত 10:06', BanglaDigits::dayPart('16 Nov, 10:06 PM', $at));
        $this->assertSame('16 Nov, রাত 10:06', BanglaDigits::dayPart('16 Nov, 10:06 রাত', $at));

        $column = LocalizedTextColumn::make('seen_at')->dateTime('d M Y, h:i A');
        $this->assertStringEndsWith(', রাত ১০:০৬', $column->formatState('2026-11-16 22:06:00'));
        $this->assertStringEndsWith(', সকাল ১০:০৬', $column->formatState('2026-11-16 10:06:00'));

        app()->setLocale('en');
        Carbon::setLocale('en');
        $this->assertSame('10:06 PM', BanglaDigits::dayPart('10:06 PM', $at));
        $this->assertSame('10:06 PM', $at->localFormat('h:i A'));
    }

    public function test_digits_become_bangla_only_in_bangla(): void
    {
        app()->setLocale('bn');
        $this->assertSame('১২৩০', BanglaDigits::localize('1230'));

        app()->setLocale('en');
        $this->assertSame('1230', BanglaDigits::localize('1230'));
    }

    public function test_filament_counts_are_in_bangla_digits_but_a_record_key_is_not(): void
    {
        app()->setLocale('bn');

        $this->assertSame('৩ টি ফলাফল', trans_choice('filament-tables::table.result_count', 3));
        $this->assertStringContainsString('আইটেম 5', __('filament-tables::table.actions.reorder_record.label', ['key' => 5]), 'A record key is an identifier.');

        app()->setLocale('en');
        $this->assertSame('3 results', trans_choice('filament-tables::table.result_count', 3));
    }

    public function test_the_app_own_translations_are_never_changed(): void
    {
        app()->setLocale('bn');

        $this->assertSame('অর্ডার #15 বদলানো হয়নি: x', __('Order #:id was not changed: :message', ['id' => 15, 'message' => 'x']));
    }

    public function test_a_table_shows_dates_in_bangla_and_keeps_identifiers_latin(): void
    {
        $company = Company::defaultCompany();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        app(CompanyContext::class)->set($company);
        $customer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01712345678']);
        Order::query()->create([
            'company_id' => $company->getKey(), 'customer_id' => $customer->getKey(), 'order_number' => 'SO-20261116-77', 'customer_name' => 'Rahim',
            'customer_phone' => '01712345678', 'order_date' => '2026-11-16', 'subtotal' => 500, 'discount' => 0, 'vat' => 0, 'shipping_fee' => 0,
            'total_amount' => 500, 'paid_amount' => 0, 'due_amount' => 500, 'status' => Order::STATUS_CONFIRMED, 'source' => Order::SOURCE_ADMIN,
        ]);
        $this->actingAs($user);

        $bangla = $this->withSession([SetAdminLocale::SESSION_KEY => 'bn'])->get('/admin/sales/orders/'.Order::query()->value('id'))->assertOk()->getContent();
        $this->assertStringContainsString('১৬ নভেম্বর ২০২৬', $bangla);
        $this->assertStringContainsString('SO-20261116-77', $bangla, 'An order number stays in Latin digits.');
        $this->assertStringContainsString('01712345678', $bangla, 'A phone number stays in Latin digits.');
        $this->assertStringNotContainsString('Nov 16, 2026', $bangla);
    }

    public function test_a_date_time_column_shows_bangla_digits_in_bangla_and_english_stays_english(): void
    {
        Carbon::setTestNow('2026-11-16 09:14:56');
        $company = Company::defaultCompany();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        app(CompanyContext::class)->set($company);
        Customer::query()->create(['name' => 'Trashed Rahim', 'phone' => '01712345679'])->delete();
        $this->actingAs($user);

        $bangla = $this->withSession([SetAdminLocale::SESSION_KEY => 'bn'])->get('/admin/sales/customers/trash')->assertOk()->getContent();
        $this->assertStringContainsString('১৬ নভেম্বর ২০২৬, সকাল ০৯:১৪', $bangla);
        $this->assertStringContainsString('01712345679', $bangla, 'A phone number stays in Latin digits.');

        app()->setLocale('en');
        Carbon::setLocale('en');
        $english = $this->withSession([SetAdminLocale::SESSION_KEY => 'en'])->get('/admin/sales/customers/trash')->assertOk()->getContent();
        // The configured local style (owner rule 2026-12-17), never the US "Nov 16, 2026".
        $this->assertStringContainsString('16 Nov 2026, 09:14 AM', $english);
        $this->assertStringNotContainsString('Nov 16, 2026', $english);
        Carbon::setTestNow();
    }
}
