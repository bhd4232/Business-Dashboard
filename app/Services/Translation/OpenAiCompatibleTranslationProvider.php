<?php

namespace App\Services\Translation;

use App\Services\Crm\AiLlmClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * An AI model behind an OpenAI-compatible chat API, such as DeepSeek, OpenAI or OpenRouter. The address (for example
 * https://api.deepseek.com) and the model name are the admin's settings, so the model can be changed without code.
 */
final class OpenAiCompatibleTranslationProvider implements CountsTokens, TranslationProvider
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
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
        $response = Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout(120)
            ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                'model' => $this->model,
                'messages' => [
                    ['role' => 'system', 'content' => TranslationPrompt::instructions($asHtml)],
                    ['role' => 'user', 'content' => $text],
                ],
            ]);

        $response->throw();
        $this->usage = (array) $response->json('usage', []);

        // A half translation must not be saved as the Bangla version of a page.
        if (in_array($response->json('choices.0.finish_reason'), ['length', 'content_filter'], true)) {
            throw new RuntimeException(AiLlmClient::problemMessage($response->json('choices.0.finish_reason') === 'length' ? AiLlmClient::CUT_OFF : AiLlmClient::REFUSED));
        }

        return TranslationPrompt::clean($response->json('choices.0.message.content'));
    }
}
