<?php

namespace App\Services\Translation;

use Illuminate\Support\Facades\Http;

/**
 * An AI model behind an OpenAI-compatible chat API, such as DeepSeek, OpenAI or OpenRouter. The address (for example
 * https://api.deepseek.com) and the model name are the admin's settings, so the model can be changed without code.
 */
final class OpenAiCompatibleTranslationProvider implements TranslationProvider
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly string $model,
    ) {}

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

        return TranslationPrompt::clean($response->json('choices.0.message.content'));
    }
}
