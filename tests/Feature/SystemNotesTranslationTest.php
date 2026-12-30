<?php

namespace Tests\Feature;

use App\Filament\Pages\NeedsAttention;
use App\Filament\Pages\SalesAutomation;
use App\Models\AttentionItem;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\ConversationModeEvent;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierStatusLog;
use App\Models\CrmAiRun;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\OrderActivityFeedService;
use App\Support\SystemText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The sentences the app itself writes into a record (why the AI did or did not answer, a courier's history line,
 * the note on a payment, a deposit line or a lead) are stored in English and said in the reader's language on
 * screen. The AI's own words, a courier's answer and anything a person typed stay as they were written.
 */
class SystemNotesTranslationTest extends TestCase
{
    use RefreshDatabase;

    /** Sentences the app stores without passing a literal to escalate(). */
    private const OTHER_SENTENCES = [
        'Daily AI run limit reached.',
        'Daily budget unavailable: check remaining budget and configured token rates.',
        'AI disabled or conversation held by staff.',
        'This QR-linked number does not allow an automatic reply in this chat.',
        'Practice mode: the AI is not live yet, so it answers only test chats.',
        'Awaiting staff review.',
        'AI reply could not be sent on WhatsApp.',
        'AI reply could not be delivered through Meta.',
        'Customer message needs a human (complaint/negotiation/human request).',
        'Customer asked about a refund or return and no saved answer covers it.',
        'Customer says they have paid; a person must check the payment.',
        'Customer asked for a phone call.',
        'Customer asked for a booking.',
        'AI flagged the question for a human.',
        'AI requested a human.',
    ];

    public function test_every_fixed_sentence_a_chat_is_handed_over_with_is_translated(): void
    {
        app()->setLocale('bn');

        $sentences = self::OTHER_SENTENCES;
        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all("/escalate\(\\\$\w+,\s*'([^']+)'\s*[,)]/", $file->getContents(), $matches);
            array_push($sentences, ...$matches[1]);
        }
        $this->assertContains('AI time or token budget reached.', $sentences);

        foreach (array_unique($sentences) as $sentence) {
            $this->assertNotSame($sentence, ConversationModeEvent::noteForScreen($sentence), "Not translated: {$sentence}");
        }
    }

    public function test_sentences_that_carry_a_number_are_translated_and_other_words_are_left_alone(): void
    {
        app()->setLocale('bn');

        $this->assertSame('খসড়া কোটেশন QT-7 দেখার জন্য তৈরি।', ConversationModeEvent::noteForScreen('Draft quotation QT-7 is ready for review.'));
        $this->assertSame(
            '৩টি রিমাইন্ডারের মধ্যে ২ নম্বরটার সময় হয়েছে। এই চ্যানেলের জন্য রিমাইন্ডারের কোনো লেখা সেভ করা নেই।',
            ConversationModeEvent::noteForScreen('Reminder 2 of 3 is due. No reminder text is saved for this channel.'),
        );
        $this->assertSame('Wants it in red.', ConversationModeEvent::noteForScreen('Wants it in red.'));
    }

    public function test_every_record_sentence_is_translated_and_the_stored_word_is_left_alone(): void
    {
        app()->setLocale('bn');

        $sentences = (new \ReflectionClass(SystemText::class))->getReflectionConstant('SENTENCES')->getValue();
        array_push($sentences,
            'Number of lots changed from 1 to 3.',
            'Amount to collect changed from BDT 1,000.00 to BDT 900.00.',
            'COD changed with the courier: asked by phone',
            'Synced from WooCommerce order #1042.',
            'Synced from Steadfast: hold',
            'Courier webhook: in_review',
            'Return requested: customer refused',
            'Courier reported: Returned',
            'Created from CRM quotation QT-9',
            'Nuport import',
            'Nuport import (bKash)',
            'Reseller advance paid online (bKash). bKash, transaction TX1 [payment #4]',
            'Reseller advance paid online (SSLCommerz). transaction TX2 [payment #5]',
            'Reseller advance payment. Nagad, sender 01700000000, transaction TX3',
            'Used for order MAIN-1',
            'Returned: order MAIN-1 (delivery charge kept)',
            'Returned: order MAIN-1 was cancelled',
            'Returned: order MAIN-1 changed to store delivery',
            'Return charge: order MAIN-1 was returned',
            'Store cost of order MAIN-1 (cash on delivery)',
            'Store cost of order MAIN-1 given back',
            'Store cost of order MAIN-1 changed by the reseller',
            'Created from an unfinished Quote form (form capture).',
            'The customer accepted quotation QT-9 from the website.',
            'Staff note: Call after 5',
            'Created by staff from an unfinished Quote form.',
            'Delivery charge of an extra shipment on invoice MAIN-1',
            'Steadfast delivery charge, as the courier reported it.',
            'Steadfast delivery charge, the rate kept for this parcel.',
            'Steadfast delivery charge (inside), from the courier settings.',
            'Steadfast return charge (outside, the area is not known), from the courier settings.',
            'Steadfast COD charge 1% of Tk 1500.',
            'Item the customer did not get: 1 × Gift bag',
        );

        foreach ($sentences as $sentence) {
            $this->assertNotSame($sentence, SystemText::forScreen($sentence), "Not translated: {$sentence}");
        }

        $this->assertSame('CRM কোটেশন QT-9 থেকে তৈরি', SystemText::forScreen('Created from CRM quotation QT-9'));
        $this->assertSame('স্টাফের নোট: Call after 5', SystemText::forScreen('Staff note: Call after 5'));
        $this->assertSame('Steadfast-এর ডেলিভারি চার্জ (ঢাকার বাইরে, এলাকা জানা যায়নি), কুরিয়ার সেটিংস থেকে।', SystemText::forScreen('Steadfast delivery charge (outside, the area is not known), from the courier settings.'));
        $this->assertSame('কাস্টমার যে আইটেম পায়নি: 1 × Gift bag', SystemText::forScreen('Item the customer did not get: 1 × Gift bag'));
        $this->assertSame('Delivered to the guard', SystemText::forScreen('Delivered to the guard'));
        $this->assertNull(SystemText::forScreen('  '));

        app()->setLocale('en');
        $this->assertSame('Reseller advance payment. Nagad, sender 01700000000, transaction TX3', SystemText::forScreen('Reseller advance payment. Nagad, sender 01700000000, transaction TX3'));
    }

    public function test_the_order_timeline_says_the_courier_lines_in_the_readers_language(): void
    {
        $company = Company::query()->create(['name' => 'Feed Co', 'slug' => 'system-feed', 'invoice_prefix' => 'SF', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['name' => 'Rina', 'role' => 'super_admin', 'is_active' => true]));
        $order = Order::query()->create(['customer_name' => 'Feed Customer', 'status' => Order::STATUS_DRAFT, 'source' => Order::SOURCE_ADMIN]);
        $provider = CourierProvider::query()->create(['company_id' => $company->getKey(), 'name' => 'Steadfast', 'slug' => 'steadfast', 'driver' => CourierProvider::DRIVER_STEADFAST, 'is_active' => true]);
        $booking = CourierBooking::query()->create([
            'company_id' => $company->getKey(), 'courier_provider_id' => $provider->getKey(), 'order_id' => $order->getKey(), 'tracking_id' => 'SF1',
            'recipient_name' => 'Feed Customer', 'cod_amount' => 500, 'status' => CourierBooking::STATUS_IN_TRANSIT, 'booked_at' => now(),
        ]);
        foreach ([[null, 'booked', 'Manual courier booking created.'], ['booked', 'in_transit', 'Synced from Steadfast: pending']] as [$from, $to, $note]) {
            CourierStatusLog::query()->create(['company_id' => $company->getKey(), 'courier_booking_id' => $booking->getKey(), 'from_status' => $from, 'to_status' => $to, 'note' => $note, 'created_by' => auth()->id()]);
        }
        app()->setLocale('bn');

        $texts = app(OrderActivityFeedService::class)->narrate($order->refresh()->load('latestCourierBooking'))->pluck('text')->implode(' | ');

        $this->assertStringContainsString('কুরিয়ার স্ট্যাটাস বদলেছেন Rina: বুক করা হয়নি → বুক হয়েছে।', $texts);
        $this->assertStringContainsString('কুরিয়ার স্ট্যাটাস বদলেছেন Rina: বুক হয়েছে → ট্রানজিটে আছে (Steadfast: pending)।', $texts);
        $this->assertStringNotContainsString('Courier status changed', $texts);
    }

    public function test_the_ai_runs_and_needs_attention_pages_show_the_sentence_in_the_readers_language(): void
    {
        $company = Company::query()->create(['name' => 'Notes Co', 'slug' => 'system-notes', 'invoice_prefix' => 'SN', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $channel = ConversationChannel::query()->create(['provider' => 'messenger', 'external_id' => 'notes-page', 'display_name' => 'Notes Page', 'access_token' => 'test', 'is_active' => true]);
        $conversation = Conversation::query()->create(['channel_id' => $channel->getKey(), 'provider' => 'messenger', 'external_contact_id' => 'psid-notes', 'contact_name' => 'Notes Customer', 'status' => 'open', 'ai_enabled' => true]);
        CrmAiRun::query()->create(['company_id' => $company->getKey(), 'conversation_id' => $conversation->getKey(), 'status' => 'handed_off', 'reason' => 'AI time or token budget reached.']);
        AttentionItem::query()->create(['company_id' => $company->getKey(), 'conversation_id' => $conversation->getKey(), 'kind' => 'booking_request', 'reason' => 'booking_requested', 'note' => 'Customer asked for a booking.', 'opened_at' => now()]);
        app()->setLocale('bn');

        Livewire::test(SalesAutomation::class)
            ->assertSee('AI-এর সময় বা টোকেনের সীমা শেষ।')
            ->assertDontSee('AI time or token budget reached.');
        Livewire::test(NeedsAttention::class)
            ->assertSee('কাস্টমার বুকিং চেয়েছেন।')
            ->assertDontSee('Customer asked for a booking.');
    }
}
