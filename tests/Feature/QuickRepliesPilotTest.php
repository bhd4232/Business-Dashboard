<?php

namespace Tests\Feature;

use App\Filament\Resources\QuickReplies\QuickReplyResource;
use App\Models\Company;
use App\Models\QuickReply;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickRepliesPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_replies_list_form_and_trash_use_the_compact_cards(): void
    {
        $this->withoutVite();

        $company = Company::query()->create([
            'name' => 'Quick Reply Co',
            'slug' => 'quick-reply-co',
            'invoice_prefix' => 'QRC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin)->withSession(['current_company_id' => $company->getKey()]);

        $reply = QuickReply::query()->create([
            'company_id' => $company->getKey(),
            'shortcut' => 'delivery',
            'body' => 'Orders inside Dhaka arrive in 1–2 working days.',
            'is_active' => true,
        ]);

        $this->get(QuickReplyResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Quick Replies'))
            ->assertSee('delivery')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-quick-reply-card', false)
            ->assertSee(__('New quick reply'));

        $this->get(QuickReplyResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('New quick reply'))
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee(__('Shortcut'));

        $this->get(QuickReplyResource::getUrl('edit', ['record' => $reply]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);

        $reply->delete();

        $this->get(QuickReplyResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-quick-reply-card', false)
            ->assertSee(__('Restore'));
    }
}
