<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Owner rule 2026-12-17: Bangladesh time on every action, set in the configuration, never UTC on one screen and local
 * time on another; always the local date style, never an international one (US "Dec 17, 2026" or ISO "2026-12-17").
 */
class LocalTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_whole_app_runs_in_the_configured_timezone(): void
    {
        $this->assertSame('Asia/Dhaka', config('app.timezone'));
        $this->assertSame('Asia/Dhaka', date_default_timezone_get());
        $this->assertSame('Asia/Dhaka', now()->getTimezone()->getName());
        $this->assertSame('+06:00', config('database.connections.mysql.timezone'), 'The database session uses the same zone.');
        $this->assertSame('+06:00', config('database.connections.mariadb.timezone'));
    }

    public function test_today_is_the_bangladesh_day_even_when_it_is_still_yesterday_in_utc(): void
    {
        // 01:30 in Dhaka = 19:30 the day before in UTC: an order made then belongs to the Dhaka day.
        $this->travelTo(CarbonImmutable::parse('2026-12-17 19:30:00', 'UTC'));

        $this->assertSame('2026-12-18', now()->toDateString());
        $this->assertSame('2026-12-18', LocalTime::today());
    }

    public function test_dates_and_times_are_shown_in_the_local_style_and_the_local_zone(): void
    {
        app()->setLocale('en');
        $utc = Carbon::parse('2026-12-17 14:30:00', 'UTC');

        $this->assertSame('17 Dec 2026', LocalTime::date($utc));
        $this->assertSame('17 Dec 2026, 08:30 PM', LocalTime::dateTime($utc), 'A UTC time is shown in Dhaka time.');
        $this->assertSame('08:30 PM', LocalTime::time($utc));
        $this->assertSame('', LocalTime::date(null));

        config(['app.date_format' => 'd/m/Y', 'app.time_format' => 'H:i']);
        $this->assertSame('17/12/2026, 20:30', LocalTime::dateTime($utc), 'The format comes from the configuration.');
    }

    public function test_filament_shows_the_configured_local_format_and_never_the_us_one(): void
    {
        app()->setLocale('en');
        $this->assertSame('d M Y', LocalTime::filamentFormat(LocalTime::dateFormat()));
        $this->assertSame('d M Y, h:i A', LocalTime::filamentFormat(LocalTime::dateTimeFormat()));

        app()->setLocale('bn');
        $this->assertSame('j F Y', LocalTime::filamentFormat(LocalTime::dateFormat()), 'Bangla: day and the full month name.');
    }

    public function test_date_pickers_use_the_local_style_on_every_device(): void
    {
        $date = DatePicker::make('day');
        $dateTime = DateTimePicker::make('at');

        $this->assertFalse($date->isNative(), 'A browser date box shows the browser\'s own (often US) style.');
        $this->assertSame('d M Y', $date->getDisplayFormat());
        $this->assertSame('d M Y, h:i A', $dateTime->getDisplayFormat());
    }

    public function test_companies_and_their_settings_show_the_configured_zone_and_format(): void
    {
        $company = Company::query()->create(['name' => 'Zone Co', 'slug' => 'zone-co', 'invoice_prefix' => 'ZON', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($company);

        $profile = app(CompanySettingsService::class)->profile();
        $this->assertSame('Asia/Dhaka', $profile['timezone'], 'A company\'s old "UTC" setting is not used for times any more.');
        $this->assertSame('d M Y', $profile['date_format']);
    }

    public function test_a_utc_time_from_outside_is_stored_as_the_same_moment_in_local_time(): void
    {
        $company = Company::query()->create(['name' => 'Moment Co', 'slug' => 'moment-co', 'invoice_prefix' => 'MOM', 'currency' => 'BDT', 'is_active' => true]);
        $utc = '2026-12-17T02:00:00Z';

        // Through a model (a webhook or a release manifest time).
        $company->forceFill(['updated_at' => Carbon::parse($utc)])->saveQuietly();
        $this->assertSame('2026-12-17 08:00:00', \Illuminate\Support\Facades\DB::table('companies')->where('id', $company->getKey())->value('updated_at'));

        // Straight through the query builder.
        \Illuminate\Support\Facades\DB::table('companies')->where('id', $company->getKey())->update(['updated_at' => Carbon::parse('2026-12-17T03:00:00+00:00')]);
        $this->assertSame('2026-12-17 09:00:00', \Illuminate\Support\Facades\DB::table('companies')->where('id', $company->getKey())->value('updated_at'));
        $this->assertTrue($company->fresh()->updated_at->equalTo(Carbon::parse('2026-12-17T03:00:00Z')), 'Read back, it is the same moment.');
        $this->assertSame(1, Company::query()->whereKey($company->getKey())->where('updated_at', '>=', Carbon::parse('2026-12-17T03:00:00Z'))->count());
    }
}
