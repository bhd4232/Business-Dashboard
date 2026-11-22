<?php

namespace Tests\Feature;

use App\Filament\Resources\ConversationChannels\ConversationChannelResource;
use App\Models\Company;
use App\Models\ConversationChannel;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatChannelsPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_channels_list_form_and_trash_use_the_compact_cards(): void
    {
        $this->withoutVite();

        $company = Company::query()->create([
            'name' => 'Chat Channel Co',
            'slug' => 'chat-channel-co',
            'invoice_prefix' => 'CCC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin)->withSession(['current_company_id' => $company->getKey()]);

        $channel = ConversationChannel::query()->create([
            'company_id' => $company->getKey(),
            'provider' => 'whatsapp',
            'display_name' => 'Pilot WhatsApp',
            'external_id' => '1234567890',
            'waba_id' => 'WABA-PILOT',
            'access_token' => 'token',
            'app_secret' => 'secret',
            'verify_token' => 'verify',
            'is_active' => true,
        ]);

        $this->get(ConversationChannelResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Chat Channels'))
            ->assertSee('Pilot WhatsApp')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-channel-card', false)
            ->assertSee(__('New chat channel'));

        $this->get(ConversationChannelResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('New chat channel'))
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee(__('Chat Channel'));

        $this->get(ConversationChannelResource::getUrl('edit', ['record' => $channel]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);

        $channel->delete();

        $this->get(ConversationChannelResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-channel-card', false)
            ->assertSee(__('Restore'));
    }
}
