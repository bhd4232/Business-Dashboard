<?php

namespace Tests\Feature;

use App\Filament\Pages\UnansweredQuestions;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\ConversationModeEvent;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Unanswered questions pilot: compact answer rows and card-only phones. */
class UnansweredQuestionsPilotTest extends TestCase
{
    use RefreshDatabase;

    private function event(Company $company): ConversationModeEvent
    {
        $channel = ConversationChannel::query()->create([
            'provider' => 'messenger',
            'external_id' => 'unanswered-pilot',
            'display_name' => 'Unanswered Page',
            'access_token' => 'test',
            'is_active' => true,
        ]);
        $conversation = Conversation::query()->create([
            'channel_id' => $channel->getKey(),
            'provider' => 'messenger',
            'external_contact_id' => 'psid-unanswered',
            'contact_name' => 'Pilot Customer',
            'status' => 'open',
            'ai_enabled' => true,
        ]);
        $conversation->messages()->create([
            'direction' => 'incoming',
            'type' => 'text',
            'body' => 'Do you repair old phones?',
            'sent_at' => now()->subMinute(),
        ]);

        return ConversationModeEvent::query()->create([
            'company_id' => $company->getKey(),
            'conversation_id' => $conversation->getKey(),
            'from_mode' => 'ai',
            'to_mode' => 'human',
            'source' => 'ai',
            'reason' => 'out_of_scope',
            'note' => 'No grounded answer for phone repair',
        ]);
    }

    private function company(): Company
    {
        $company = Company::query()->create([
            'name' => 'Unanswered Pilot Co',
            'slug' => 'unanswered-pilot-co',
            'invoice_prefix' => 'UNP',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        return $company;
    }

    public function test_unanswered_questions_use_compact_rows_and_a_phone_card(): void
    {
        $company = $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $event = $this->event($company);

        Livewire::test(UnansweredQuestions::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$event])
            ->assertSee('Pilot Customer')
            ->assertSee('Do you repair old phones?')
            ->assertSee('No grounded answer for phone repair')
            ->assertSeeHtml('zz-unanswered-page')
            ->assertSeeHtml('zz-unanswered-card')
            ->assertSeeHtml('zz-rcard-body')
            ->assertTableActionVisible('addFaq', $event)
            ->assertTableActionVisible('addKnowledge', $event)
            ->assertTableActionVisible('inbox', $event);
    }

    public function test_unanswered_questions_labels_work_in_bangla(): void
    {
        $company = $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->event($company);

        $this->app->setLocale('bn');

        Livewire::test(UnansweredQuestions::class)
            ->assertOk()
            ->assertSee(__('Unanswered questions'))
            ->assertSee(__('Customer asked'))
            ->assertSee(__('Add FAQ answer'))
            ->assertSee(__('Add to knowledge base'));

        $this->app->setLocale('en');
    }

    public function test_the_reason_and_the_time_are_written_for_the_reader(): void
    {
        $company = $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $event = $this->event($company);
        $event->forceFill(['note' => 'AI confidence 0.42 below threshold.'])->save();
        $this->app->setLocale('bn');

        Livewire::test(UnansweredQuestions::class)
            ->assertSee('AI তার উত্তরে মাত্র ৪২% নিশ্চিত ছিল।')
            ->assertDontSee('below threshold');

        $event->forceFill(['note' => 'AI flagged the question for a human.'])->save();
        Livewire::test(UnansweredQuestions::class)->assertSee('AI একজন মানুষকে উত্তর দিতে বলেছে।');

        $this->app->setLocale('en');
    }

    public function test_the_list_is_searched_by_name_or_number_and_answers_are_saved(): void
    {
        $company = $this->company();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $event = $this->event($company);
        $event->conversation->forceFill(['contact_phone' => '8801711000009'])->save();

        Livewire::test(UnansweredQuestions::class)
            ->searchTable('০১৭১১০০০০০৯')
            ->assertCanSeeTableRecords([$event])
            ->searchTable('nobody')
            ->assertCanNotSeeTableRecords([$event])
            ->searchTable('')
            ->callTableAction('addKnowledge', $event, data: ['title' => 'Phone repair', 'content' => 'We do not repair phones.'])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('knowledge_documents', ['company_id' => $company->getKey(), 'title' => 'Phone repair']);
    }

    public function test_unanswered_questions_share_the_phone_card(): void
    {
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('<div class="fi-grid">', File::get(resource_path('views/filament/pages/unanswered-questions.blade.php')));
        $this->assertStringContainsString('<x-record-card', File::get(resource_path('views/filament/unanswered-questions/card.blade.php')));
        $this->assertStringContainsString('.zz-card-list-page .fi-ta-row > .fi-ta-cell-phone-card {', $theme);
    }
}
