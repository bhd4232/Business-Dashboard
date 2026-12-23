<?php

namespace Tests\Feature;

use App\Console\Commands\WhatsAppNumberReport;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppNumberReportCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_are_normalised_and_classified(): void
    {
        $this->assertSame(['dialable', '8801711000001'], WhatsAppNumberReport::classify('01711000001'));
        $this->assertSame(['dialable', '8801711000001'], WhatsAppNumberReport::classify('+880 1711-000001'));
        $this->assertSame(['dialable', '8801711000001'], WhatsAppNumberReport::classify('8801711000001@c.us'));
        $this->assertSame(['dialable', '8801711000001'], WhatsAppNumberReport::classify('8801711000001@s.whatsapp.net'));
        $this->assertSame(['dialable', '971501234567'], WhatsAppNumberReport::classify('+971 50 123 4567'));
        $this->assertSame(['lid', null], WhatsAppNumberReport::classify('123456789012345@lid'));
        $this->assertSame(['other', null], WhatsAppNumberReport::classify('120363000000000000@g.us'));
        $this->assertSame(['other', null], WhatsAppNumberReport::classify('12345'));
        $this->assertSame(['empty', null], WhatsAppNumberReport::classify(null));
        $this->assertSame(['empty', null], WhatsAppNumberReport::classify('  '));
    }

    public function test_report_counts_per_channel_overlap_and_duplicates_without_showing_numbers(): void
    {
        $company = $this->company();
        $other = $this->company();
        $web = $this->channel($company, 'web', 'Whatsapp Business');
        $cloud = $this->channel($company, 'cloud_api', 'WhatsApp Cloud Api');
        $foreign = $this->channel($other, 'cloud_api', 'Other company');

        // Web channel: one number written three ways (2 duplicates), one more number, one @lid, one empty.
        $this->conversation($web, '8801711000001', '01711000001');
        $this->conversation($web, '8801711000001@c.us', null);
        $this->conversation($web, 'x-1', '+880 1711-000001');
        $this->conversation($web, '8801811000002', '8801811000002');
        $this->conversation($web, '123456789012345@lid', null);
        $this->conversation($web, null, '');
        // Cloud channel: one number also on the web channel, one only here, one group ID.
        $this->conversation($cloud, '8801811000002', null);
        $this->conversation($cloud, '8801911000003', null);
        $this->conversation($cloud, '120363000000000000@g.us', null);
        // Another company's chat is never counted.
        $this->conversation($foreign, '8801511000009', null);

        $before = Conversation::withoutGlobalScopes()->count();

        $this->assertSame(0, Artisan::call('crm:whatsapp-number-report', ['--company' => $company->id]));
        $output = Artisan::output();

        $this->assertMatchesRegularExpression('/Whatsapp Business\s*\|\s*web\s*\|\s*6\s*\|\s*4\s*\|\s*2\s*\|\s*2\s*\|\s*1\s*\|\s*1\s*\|\s*0\s*\|\s*1\s*\|/', $output);
        $this->assertMatchesRegularExpression('/WhatsApp Cloud Api\s*\|\s*cloud_api\s*\|\s*3\s*\|\s*2\s*\|\s*2\s*\|\s*0\s*\|\s*0\s*\|\s*0\s*\|\s*1\s*\|\s*0\s*\|/', $output);
        $this->assertStringContainsString('Records checked overall: 9 (dialable 6 + @lid 1 + other 1 + empty 1)', $output);
        $this->assertStringContainsString('Unique dialable numbers overall: 3', $output);
        $this->assertStringContainsString('Numbers present in more than one of these channels: 1', $output);
        $this->assertStringNotContainsString('Other company', $output);
        $this->assertDoesNotMatchRegularExpression('/0?1[5-9]11000\d{3}/', $output);
        $this->assertSame($before, Conversation::withoutGlobalScopes()->count());

        $this->assertSame(0, Artisan::call('crm:whatsapp-number-report', ['--channel' => [$cloud->id]]));
        $this->assertStringContainsString('Records checked overall: 3', Artisan::output());
    }

    public function test_without_a_company_or_channel_it_stops(): void
    {
        $this->assertSame(1, Artisan::call('crm:whatsapp-number-report'));
    }

    protected function company(): Company
    {
        $suffix = Str::random(6);

        return Company::query()->create([
            'name' => 'Report Co '.$suffix, 'slug' => 'report-co-'.Str::lower($suffix), 'invoice_prefix' => 'R'.Str::upper(substr($suffix, 0, 2)),
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
    }

    protected function channel(Company $company, string $type, string $name): ConversationChannel
    {
        return ConversationChannel::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'provider' => 'whatsapp',
            'connection_type' => $type,
            'external_id' => 'report-'.Str::random(8),
            'display_name' => $name,
            'is_active' => true,
        ]);
    }

    protected function conversation(ConversationChannel $channel, ?string $externalId, ?string $phone): void
    {
        Conversation::withoutGlobalScopes()->create([
            'company_id' => $channel->company_id,
            'channel_id' => $channel->id,
            'provider' => 'whatsapp',
            'external_contact_id' => $externalId,
            'contact_phone' => $phone,
            'status' => 'open',
        ]);
    }
}
