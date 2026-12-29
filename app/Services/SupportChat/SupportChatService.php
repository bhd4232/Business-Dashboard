<?php

namespace App\Services\SupportChat;

use App\Models\Company;
use App\Models\Product;
use App\Models\SupportChatMessage;
use App\Models\SupportChatThread;
use App\Services\Ai\AiUsage;
use App\Services\CourierAlertService;
use App\Services\Crm\AiLlmClient;
use App\Services\Crm\AiReplyService;
use App\Services\Crm\AiSettingsService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The support bot for the website and every dashboard
 * (19_SUPPORT_CHAT_PLAN.md). One engine, but every call carries the company
 * and the surface, and every query filters on both plus the thread owner, so
 * a chat, a guide or a phone number of one dashboard never reaches another.
 *
 * Order of answers: a person is asked for -> the surface's phone / WhatsApp;
 * a saved answer; the company AI (only when it is on and live) answering from
 * this surface's passages; the best passage as it is; and last the contact
 * details. The AI may not quote an amount the passages did not contain.
 */
class SupportChatService
{
    public const MAX_TEXT = 1000;

    public const HISTORY = 8;

    /** Wording that asks for a person or a contact number (on top of the Inbox's human and complaint words). */
    public const PERSON_WORDS = [
        'মানুষের সাথে', 'মানুষের সঙ্গে', 'কারো সাথে কথা', 'কারও সাথে কথা', 'কথা বলতে চাই', 'কথা বলব', 'কথা বলবো',
        'কাস্টমার কেয়ার', 'সাপোর্ট নাম্বার', 'সাপোর্ট নম্বর', 'ফোন নাম্বার', 'ফোন নম্বর', 'মোবাইল নাম্বার', 'হোয়াটসঅ্যাপ নাম্বার', 'যোগাযোগ',
        'hotline', 'helpline', 'customer care', 'customer service', 'real person', 'representative', 'talk to someone', 'speak to someone',
        'speak with', 'talk to a', 'talk to your', 'contact number', 'phone number', 'whatsapp number', 'call you', 'contact you', 'contact us',
    ];

    public function __construct(
        protected SupportChatSettingsService $settings,
        protected SupportChatKnowledge $knowledge,
        protected AiSettingsService $aiSettings,
    ) {}

    public static function visitorKey(string $token): string
    {
        return 'visitor:'.hash('sha256', $token);
    }

    public static function accountKey(string $guard, int|string $id): string
    {
        return $guard.':'.$id;
    }

    /** The owner's open thread on this surface, or a new one that starts with the greeting. */
    public function openThread(Company $company, string $surface, string $ownerKey, array $profile = []): SupportChatThread
    {
        $thread = SupportChatThread::query()
            ->where('company_id', $company->getKey())->where('surface', $surface)->where('owner_key', $ownerKey)
            ->where('status', 'open')->latest('id')->first();

        if ($thread) {
            return $thread;
        }

        $thread = SupportChatThread::query()->create([
            'company_id' => $company->getKey(), 'surface' => $surface, 'owner_key' => $ownerKey, 'status' => 'open',
            'contact_name' => Str::limit(trim((string) ($profile['name'] ?? '')), 120, '') ?: null,
            'contact_phone' => Str::limit(trim((string) ($profile['phone'] ?? '')), 30, '') ?: null,
            'last_message_at' => now(),
        ]);
        $this->record($thread, 'assistant', $this->greeting($company, $surface), 'greeting');

        return $thread;
    }

    /** Close the owner's open thread, so the next open starts a fresh chat. */
    public function closeThread(Company $company, string $surface, string $ownerKey): void
    {
        SupportChatThread::query()
            ->where('company_id', $company->getKey())->where('surface', $surface)->where('owner_key', $ownerKey)
            ->where('status', 'open')->update(['status' => 'closed']);
    }

    /** @return list<array{id:int,role:string,body:string,source:?string,contact:?array,at:string}> */
    public function messages(SupportChatThread $thread, int $afterId = 0): array
    {
        return SupportChatMessage::query()
            ->where('company_id', $thread->company_id)->where('surface', $thread->surface)->where('thread_id', $thread->getKey())
            ->where('id', '>', $afterId)->orderBy('id')->limit(100)->get()
            ->map(fn (SupportChatMessage $message): array => $this->present($message))->all();
    }

    /**
     * Take what the person typed and answer it.
     *
     * @return list<array{id:int,role:string,body:string,source:?string,contact:?array,at:string}> the new messages, the person's first
     */
    public function send(SupportChatThread $thread, string $text): array
    {
        $text = trim(mb_substr($text, 0, self::MAX_TEXT));
        abort_if($text === '', 422);

        $company = Company::query()->findOrFail($thread->company_id);
        $mine = $this->record($thread, 'user', $text, 'visitor');
        $reply = $this->answer($company, $thread, $text);
        $answer = $this->record($thread, 'assistant', $reply['body'], $reply['source'], $reply['meta'] ?? null);

        return [$this->present($mine), $this->present($answer)];
    }

    /** @return array{body:string,source:string,meta?:array} */
    protected function answer(Company $company, SupportChatThread $thread, string $text): array
    {
        $surface = $thread->surface;

        if ($this->asksForPerson($text)) {
            $this->markAskedForPerson($company, $thread);

            return $this->contactReply($company, $surface);
        }

        if ($saved = $this->knowledge->savedAnswer($company, $surface, $text)) {
            return ['body' => $saved, 'source' => 'saved_answer'];
        }

        $passages = $this->knowledge->passages($company, $surface, $text);
        $facts = $surface === SupportSurface::WEBSITE ? $this->productFacts($company, $text) : [];

        if ($ai = $this->aiReply($company, $thread, $text, $passages, $facts)) {
            return ['body' => $ai, 'source' => 'ai'];
        }

        if ($passages !== []) {
            return ['body' => $passages[0], 'source' => 'guide'];
        }
        if ($facts !== []) {
            return ['body' => implode("\n", $facts), 'source' => 'guide'];
        }

        $contact = $this->contactReply($company, $surface);

        return [
            'body' => __('I do not have an answer to this yet.').' '.$contact['body'],
            'source' => 'fallback',
            'meta' => $contact['meta'] ?? null,
        ];
    }

    public function asksForPerson(string $text): bool
    {
        $lower = Str::lower($text);

        return Str::contains($lower, array_map('mb_strtolower', [
            ...AiReplyService::HUMAN_KEYWORDS,
            ...AiReplyService::COMPLAINT_KEYWORDS,
            ...self::PERSON_WORDS,
        ]));
    }

    /** @return array{body:string,source:string,meta:array} */
    public function contactReply(Company $company, string $surface): array
    {
        $contact = $this->settings->contact($company, $surface);
        $lines = [];
        if ($contact['phone'] !== '' || $contact['whatsapp'] !== '') {
            $lines[] = __('You can talk to our team directly.');
            if ($contact['phone'] !== '') {
                $lines[] = __('Phone: :number', ['number' => $contact['phone']]);
            }
            if ($contact['whatsapp'] !== '') {
                $lines[] = __('WhatsApp: :number', ['number' => $contact['whatsapp']]);
            }
            if ($contact['hours'] !== '') {
                $lines[] = __('Hours: :hours', ['hours' => $contact['hours']]);
            }
        } else {
            $lines[] = __('Our team will help you. No phone number has been added yet, so please try again a little later.');
        }

        return [
            'body' => implode("\n", $lines),
            'source' => 'contact',
            'meta' => ['contact' => Arr::only($contact, ['phone', 'whatsapp', 'phone_url', 'whatsapp_url', 'hours'])],
        ];
    }

    protected function markAskedForPerson(Company $company, SupportChatThread $thread): void
    {
        $first = $thread->asked_person_at === null;
        $thread->forceFill(['asked_person_at' => now()])->save();

        if (! $first || ! $this->settings->all($company, $thread->surface)['alert_staff']) {
            return;
        }

        // The alert names the surface only, never the chat, so a dashboard's chat stays inside that dashboard.
        try {
            app(CourierAlertService::class)->alert(
                (int) $company->getKey(),
                'support-chat',
                "thread-{$thread->getKey()}",
                __('Someone asked for a person'),
                __('Support chat: :surface', ['surface' => SupportSurface::label($thread->surface)]),
            );
        } catch (\Throwable $exception) {
            Log::warning('Support chat alert failed.', ['error' => $exception->getMessage()]);
        }
    }

    /**
     * The company AI answers from the given passages only. Returns null when
     * the AI is off, not live, over its daily limit, has nothing to quote, says
     * it cannot answer, fails, or quotes an amount that is not in the passages.
     *
     * @param  list<string>  $passages
     * @param  list<string>  $facts
     */
    protected function aiReply(Company $company, SupportChatThread $thread, string $text, array $passages, array $facts): ?string
    {
        $surface = $thread->surface;
        $ai = $this->aiSettings->all($company, AiSettingsService::TOOL_MESSAGING);
        if (! $this->settings->all($company, $surface)['ai_enabled'] || ! $ai['enabled'] || blank($ai['api_key']) || ! $ai['ai_live']) {
            return null;
        }
        $quotable = [...$passages, ...$facts];
        if ($quotable === []) {
            return null;
        }

        $key = "support-chat:ai:{$company->getKey()}:".now()->format('Y-m-d');
        Cache::add($key, 0, now()->addDay());
        if (Cache::increment($key) > (int) $ai['daily_run_limit']) {
            return null;
        }

        $system = SupportSurface::rules($surface)
            ."\n\nIf you cannot answer from the passages, reply with exactly NO_ANSWER and nothing else."
            ."\n\nPassages you may quote:\n- ".implode("\n- ", array_map(fn (string $item): string => str_replace("\n", ' ', $item), $quotable));

        try {
            $client = (new AiLlmClient($ai['api_format'], $ai['api_key'], $ai['model'], $ai['base_url'] ?: null, 25, 1500))->logAs(AiUsage::SUPPORT_CHAT, (int) $company->getKey());
            $reply = $client->chat($system, $this->history($thread, $text), []);
            $answer = $reply['problem'] === null ? trim((string) ($reply['text'] ?? '')) : '';
        } catch (\Throwable $exception) {
            Log::warning('Support chat AI failed.', ['surface' => $surface, 'error' => $exception->getMessage()]);

            return null;
        }

        if ($answer === '' || Str::contains($answer, 'NO_ANSWER') || ! $this->amountsAreQuoted($answer, implode(' ', $quotable))) {
            return null;
        }

        return Str::limit($answer, 1500, '');
    }

    /** The last few turns of this thread as the AI expects them: starts with the person, roles alternate. */
    protected function history(SupportChatThread $thread, string $current): array
    {
        $rows = SupportChatMessage::query()
            ->where('company_id', $thread->company_id)->where('surface', $thread->surface)->where('thread_id', $thread->getKey())
            ->whereIn('source', ['visitor', 'ai', 'saved_answer', 'guide'])
            ->latest('id')->limit(self::HISTORY)->get()->reverse();

        $turns = [];
        foreach ($rows as $row) {
            $role = $row->role === 'user' ? 'user' : 'assistant';
            if ($turns !== [] && $turns[array_key_last($turns)]['role'] === $role) {
                $turns[array_key_last($turns)]['content'] .= "\n".$row->body;

                continue;
            }
            $turns[] = ['role' => $role, 'content' => $row->body];
        }
        while ($turns !== [] && $turns[0]['role'] !== 'user') {
            array_shift($turns);
        }
        if ($turns === [] || $turns[array_key_last($turns)]['role'] !== 'user') {
            $turns[] = ['role' => 'user', 'content' => $current];
        }

        return $turns;
    }

    /** Every number of three digits or more in the answer must be in the passages (Bangla digits count). */
    protected function amountsAreQuoted(string $answer, string $source): bool
    {
        $digits = fn (string $value): string => strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $allowed = preg_replace('/(?<=\d),(?=\d)/', '', $digits($source)) ?? '';
        preg_match_all('/\d{3,}/', preg_replace('/(?<=\d),(?=\d)/', '', $digits($answer)) ?? '', $found);

        foreach ($found[0] as $number) {
            if (! str_contains($allowed, $number)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Website only: price and stock of the products whose name a visitor typed.
     *
     * @return list<string>
     */
    protected function productFacts(Company $company, string $text): array
    {
        $tokens = array_values(array_filter(
            preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            fn (string $word): bool => mb_strlen($word) >= 3,
        ));
        if ($tokens === []) {
            return [];
        }

        $products = Product::query()->where('company_id', $company->getKey())->where('is_active', true)
            ->where(function ($query) use ($tokens): void {
                foreach (array_slice($tokens, 0, 6) as $token) {
                    $query->orWhere('name', 'like', '%'.$token.'%');
                }
            })->limit(3)->get();

        return $products->map(fn (Product $product): string => __(':name: price :price BDT, :stock', [
            'name' => $product->name,
            'price' => number_format((float) $product->selling_price, 0, '.', ''),
            'stock' => (int) $product->stock > 0 ? __('in stock') : __('out of stock'),
        ]))->all();
    }

    protected function greeting(Company $company, string $surface): string
    {
        $greeting = trim($this->settings->all($company, $surface)['greeting']);

        return $greeting !== '' ? $greeting : __('Hello! How can I help you?');
    }

    protected function record(SupportChatThread $thread, string $role, string $body, ?string $source, ?array $meta = null): SupportChatMessage
    {
        $message = SupportChatMessage::query()->create([
            'company_id' => $thread->company_id, 'thread_id' => $thread->getKey(), 'surface' => $thread->surface,
            'role' => $role, 'body' => $body, 'source' => $source, 'meta' => $meta,
        ]);
        $thread->forceFill(['last_message_at' => now()])->save();

        return $message;
    }

    protected function present(SupportChatMessage $message): array
    {
        return [
            'id' => (int) $message->getKey(),
            'role' => $message->role,
            'body' => $message->body,
            'source' => $message->source,
            'contact' => $message->source === 'contact' || $message->source === 'fallback' ? ($message->meta['contact'] ?? null) : null,
            'at' => $message->created_at?->toIso8601String() ?? now()->toIso8601String(),
        ];
    }
}
