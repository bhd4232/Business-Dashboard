<?php

namespace App\Services\Ai;

use App\Models\AiContentDraft;
use App\Models\Company;
use App\Models\Product;
use App\Services\Crm\AiLlmClient;
use App\Services\Crm\AiSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Writes drafts of social posts, product descriptions, ad text and SMS offers from a product's real details and the
 * person's notes. Drafts are only saved: a person reads, edits and approves them before anything is used.
 */
class ContentWriter
{
    public const MAX_VERSIONS = 3;

    protected const MAX_TOKENS = 4096;

    /** Below the web server's 120 second limit. */
    protected const TIMEOUT_SECONDS = 90;

    /** @var array<string, string> */
    private const TYPE_BRIEFS = [
        AiContentDraft::TYPE_CAPTION => 'a Facebook / Instagram post: an opening line that catches the eye, a few short lines about the product, a call to action and a few relevant hashtags. Leave "headline" empty.',
        AiContentDraft::TYPE_PRODUCT_DESCRIPTION => 'a product description for an online shop page: a short opening line, then what it is and why it helps, in short paragraphs or bullet points. No hashtags. Leave "headline" empty.',
        AiContentDraft::TYPE_AD_COPY => 'an advertisement: "headline" of at most 40 characters and "text" (the primary text) of at most 300 characters.',
        AiContentDraft::TYPE_SMS => 'an SMS offer: one short message of at most 130 characters in Bengali or 300 in English, with no emojis and no hashtags. Leave "headline" empty.',
    ];

    public function __construct(protected AiSettingsService $settings, protected AiWritingStyle $style) {}

    /** What is missing before anything can be written, in words for the person, or null when it is ready. */
    public function problem(?Company $company): ?string
    {
        if ($company === null) {
            return __('Select a company first');
        }

        $config = $this->settings->all($company, AiSettingsService::TOOL_CONTENT);

        return ! $config['enabled'] || blank($config['api_key'])
            ? __('Turn on Content Creation and add its API key on Settings → Integrations → AI Integration → Content Creation first.')
            : null;
    }

    /** @return Collection<int, AiContentDraft> */
    public function write(Company $company, string $type, string $language, ?Product $product, string $notes, bool $withPrice, int $versions, ?int $userId): Collection
    {
        if (($problem = $this->problem($company)) !== null) {
            throw new RuntimeException($problem);
        }

        $type = array_key_exists($type, AiContentDraft::TYPES) ? $type : AiContentDraft::TYPE_CAPTION;
        $language = array_key_exists($language, AiWritingStyle::LANGUAGES) ? $language : AiWritingStyle::LANGUAGE_BANGLA;
        $versions = max(1, min(self::MAX_VERSIONS, $versions));
        $notes = mb_substr(trim($notes), 0, 1000);

        if ($product === null && $notes === '') {
            throw new RuntimeException(__('Pick a product or say what to write about.'));
        }

        $config = $this->settings->all($company, AiSettingsService::TOOL_CONTENT);
        $client = (new AiLlmClient($config['api_format'], $config['api_key'], $config['model'], $config['base_url'] ?: null, self::TIMEOUT_SECONDS, self::MAX_TOKENS))
            ->logAs(AiUsage::CONTENT, $company->getKey());

        $result = $client->chat($this->systemPrompt($company, $type, $language, $versions), [
            ['role' => 'user', 'content' => json_encode(array_filter([
                'product' => $product === null ? null : $this->productFacts($company, $product, $withPrice),
                'notes' => $notes === '' ? null : $notes,
            ]), JSON_UNESCAPED_UNICODE)],
        ], []);

        if ($result['problem'] !== null) {
            throw new RuntimeException(AiLlmClient::problemMessage($result['problem']));
        }

        return $this->parse((string) $result['text'], $versions)->map(fn (array $version): AiContentDraft => AiContentDraft::query()->create([
            'company_id' => $company->getKey(),
            'user_id' => $userId,
            'product_id' => $product?->getKey(),
            'type' => $type,
            'language' => $language,
            'brief' => $notes === '' ? null : $notes,
            'headline' => $type === AiContentDraft::TYPE_AD_COPY && $version['headline'] !== '' ? mb_substr($version['headline'], 0, 255) : null,
            'content' => $version['text'],
        ]));
    }

    private function systemPrompt(Company $company, string $type, string $language, int $versions): string
    {
        $brief = self::TYPE_BRIEFS[$type];

        return <<<PROMPT
            You are a copywriter for "{$company->name}", a Bangladeshi online shop. Write {$versions} different versions of {$brief}

            Answer with a JSON array only, one object per version: {"headline": "...", "text": "..."}. No prose and no code fences.

            Rules:
            - Use only the facts given in the input. Never invent a price, discount, stock quantity, delivery time, warranty, size, material or any other promise.
            - Mention a price only when one is given, exactly as given.
            PROMPT.$this->style->instructions($company, $language);
    }

    /** @return array<string, string> the product's real details, the only facts the writer may use */
    private function productFacts(Company $company, Product $product, bool $withPrice): array
    {
        $description = strip_tags(html_entity_decode((string) ($product->description ?: $product->short_description), ENT_QUOTES | ENT_HTML5));
        $facts = [
            'name' => (string) $product->name,
            'description' => Str::limit(trim((string) preg_replace('/\s+/u', ' ', $description)), 1500),
        ];

        if ($withPrice && $product->baseSellingPrice() > 0) {
            $facts['price'] = ($company->currency ?: 'BDT').' '.$product->baseSellingPrice();
        }

        return array_filter($facts);
    }

    /** @return Collection<int, array{headline: string, text: string}> */
    private function parse(string $text, int $versions): Collection
    {
        $start = strpos($text, '[');
        $end = strrpos($text, ']');
        $decoded = $start !== false && $end !== false && $end > $start
            ? json_decode(substr($text, $start, $end - $start + 1), true)
            : null;

        $drafts = collect(is_array($decoded) ? $decoded : [])
            ->filter(fn ($item): bool => is_array($item) && is_string($item['text'] ?? null) && trim($item['text']) !== '')
            ->map(fn (array $item): array => [
                'headline' => is_string($item['headline'] ?? null) ? trim($item['headline']) : '',
                'text' => trim($item['text']),
            ])
            ->take($versions)
            ->values();

        if ($drafts->isEmpty()) {
            throw new RuntimeException(__('The AI did not return usable drafts. Please try again.'));
        }

        return $drafts;
    }
}
