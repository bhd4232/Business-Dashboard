<?php

namespace App\Services\Translation;

use App\Services\Crm\AiLlmClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Anthropic Claude through the Messages API. The model name is the admin's setting. */
final class AnthropicTranslationProvider implements CountsTokens, TranslationProvider
{
    public const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    /** The version of the Messages API this request follows. */
    public const API_VERSION = '2023-06-01';

    /** Anthropic asks for a maximum; a long product page can need many thousand characters of Bangla. */
    private const MAX_OUTPUT_TOKENS = 16000;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
    ) {}

    /** @var array<string, mixed> */
    private array $usage = [];

    public function lastUsage(): array
    {
        return $this->usage;
    }

    public function translate(string $text, bool $asHtml): string
    {
        $response = Http::withHeaders([
            'x-api-key' => $this->apiKey,
            'anthropic-version' => self::API_VERSION,
        ])
            ->acceptJson()
            ->timeout(120)
            ->post(self::ENDPOINT, [
                'model' => $this->model,
                'max_tokens' => self::MAX_OUTPUT_TOKENS,
                'system' => TranslationPrompt::instructions($asHtml),
                'messages' => [['role' => 'user', 'content' => $text]],
            ]);

        $response->throw();
        $this->usage = (array) $response->json('usage', []);

        // A half translation must not be saved as the Bangla version of a page.
        if (in_array($response->json('stop_reason'), ['max_tokens', 'model_context_window_exceeded', 'refusal'], true)) {
            throw new RuntimeException(AiLlmClient::problemMessage($response->json('stop_reason') === 'refusal' ? AiLlmClient::REFUSED : AiLlmClient::CUT_OFF));
        }

        $output = '';

        foreach ((array) $response->json('content', []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text') {
                $output .= (string) ($block['text'] ?? '');
            }
        }

        return TranslationPrompt::clean($output);
    }
}
