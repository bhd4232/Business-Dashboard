<?php

namespace App\Services\Crm;

use App\Services\Ai\AiUsage;
use App\Support\AiModelCatalog;
use App\Support\SecretScrubber;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Thin format-agnostic tool-calling client — speaks either the Anthropic
 * Messages API or the OpenAI Chat Completions shape. The OpenAI shape is
 * what nearly every non-Anthropic LLM provider speaks today (OpenAI itself,
 * DeepSeek, Groq, Mistral, OpenRouter, xAI, self-hosted Ollama/vLLM, ...),
 * so `$apiFormat` + an optional `$baseUrl` override is enough to add any of
 * them without a code change — only the two genuinely different wire
 * protocols are hardcoded here, not a closed list of providers.
 *
 * Returns a normalized shape:
 * ['text' => ?string, 'tool_calls' => [['id','name','input'], ...], 'usage' => array, 'problem' => ?string]
 * `problem` is null, CUT_OFF (the reply ran out of room, so it is incomplete) or REFUSED (the model declined).
 * A caller that acts on the reply must check it: a half reply must never be sent to a customer or saved.
 *
 * Always mocked with Http::fake() in tests — never called live there.
 */
class AiLlmClient
{
    public const DEFAULT_ANTHROPIC_URL = 'https://api.anthropic.com/v1/messages';

    public const DEFAULT_OPENAI_URL = 'https://api.openai.com/v1/chat/completions';

    /** The reply stopped before the model had finished. */
    public const CUT_OFF = 'cut_off';

    /** The model declined to answer. */
    public const REFUSED = 'refused';

    /**
     * Extra room for a model that thinks before it answers: the provider's output limit covers the thinking and
     * the answer together, so a limit sized for the answer alone can leave nothing but thinking.
     */
    public const THINKING_ALLOWANCE = 4096;

    /** What to tell a person when a reply cannot be used. */
    public static function problemMessage(string $problem): string
    {
        return $problem === self::REFUSED
            ? __('The AI declined to answer this request. Try rewording it, or do it by hand.')
            : __('The AI\'s answer was cut off before it finished. Try again with less text, or ask for something shorter.');
    }

    /** What the call is for and whose it is, when it goes into the AI usage log. */
    private ?string $feature = null;

    private ?int $companyId = null;

    public function __construct(
        protected string $apiFormat,
        protected string $apiKey,
        protected string $model,
        protected ?string $baseUrl = null,
        protected int $timeoutSeconds = 60,
        protected int $maxTokens = 1024,
    ) {}

    /** Log every call (App\Services\Ai\AiUsage) and stop it when the company's monthly budget is used up. */
    public function logAs(string $feature, ?int $companyId): static
    {
        $this->feature = $feature;
        $this->companyId = $companyId;

        return $this;
    }

    /**
     * @param  array  $messages  normalized: [['role' => user|assistant, 'content' => string|array], ...]
     * @param  array  $tools  normalized tool definitions: [['name','description','input_schema'], ...]
     */
    public function chat(string $system, array $messages, array $tools): array
    {
        $url = $this->baseUrl ?: ($this->apiFormat === 'openai' ? self::DEFAULT_OPENAI_URL : self::DEFAULT_ANTHROPIC_URL);

        if ($this->feature === null) {
            return $this->send($url, $system, $messages, $tools);
        }

        $usage = app(AiUsage::class);
        $usage->ensureAllowed($this->companyId, $this->feature, $this->model);
        $row = ['provider' => (string) parse_url($url, PHP_URL_HOST), 'model' => $this->model];
        $started = microtime(true);

        try {
            $reply = $this->send($url, $system, $messages, $tools);
        } catch (Throwable $exception) {
            $usage->record($this->companyId, $this->feature, [
                ...$row,
                'status' => AiUsage::FAILED,
                'error' => SecretScrubber::scrub($exception->getMessage(), [$this->apiKey]),
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);

            throw $exception;
        }

        $usage->record($this->companyId, $this->feature, [
            ...$row,
            ...AiUsage::tokens($reply['usage']),
            'status' => $reply['problem'] ?? AiUsage::OK,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        return $reply;
    }

    protected function send(string $url, string $system, array $messages, array $tools): array
    {
        // Say which model to use instead of letting the provider answer "not found". A proxy may still serve it.
        if (in_array(parse_url($url, PHP_URL_HOST), ['api.openai.com', 'api.anthropic.com'], true) && AiModelCatalog::isRetired($this->model)) {
            throw new RuntimeException((string) AiModelCatalog::message($this->model));
        }

        return $this->apiFormat === 'openai'
            ? $this->chatOpenAiCompatible($url, $system, $messages, $tools)
            : $this->chatAnthropic($url, $system, $messages, $tools);
    }

    protected function chatAnthropic(string $url, string $system, array $messages, array $tools): array
    {
        $reply = Http::withHeaders([
            'x-api-key' => $this->apiKey,
            'anthropic-version' => '2023-06-01',
        ])->timeout($this->timeoutSeconds)->connectTimeout(min(10, $this->timeoutSeconds))->post($url, array_filter([
            'model' => $this->model,
            'max_tokens' => $this->outputLimit(),
            'system' => $system,
            'messages' => $messages,
            // No tools at all (a plain-text call) means no `tools` key: some providers refuse an empty list.
            'tools' => $tools ?: null,
        ], fn (mixed $value): bool => $value !== null))->throw();
        $response = $reply->json();

        $text = null;
        $toolCalls = [];

        foreach ($response['content'] ?? [] as $block) {
            if (($block['type'] ?? null) === 'text') {
                $text = trim(($text ?? '').' '.$block['text']);
            } elseif (($block['type'] ?? null) === 'tool_use') {
                $toolCalls[] = [
                    'id' => $block['id'] ?? uniqid('tool_'),
                    'name' => $block['name'] ?? '',
                    'input' => (array) ($block['input'] ?? []),
                ];
            }
        }

        return [
            'text' => $text,
            'tool_calls' => $toolCalls,
            'usage' => (array) ($response['usage'] ?? []),
            'raw_content' => $this->echoableContent($response['content'] ?? [], $reply->body()),
            'problem' => match ($response['stop_reason'] ?? null) {
                'refusal' => self::REFUSED,
                'max_tokens', 'model_context_window_exceeded' => self::CUT_OFF,
                default => null,
            },
        ];
    }

    /**
     * The blocks to send back on the next tool round. A tool_use input must stay the JSON object the model sent:
     * PHP turns an empty object into [] and the API then refuses the whole request ("input: Input should be a
     * valid dictionary"), which broke every tool that takes no arguments. Decoding the reply a second time,
     * without turning objects into arrays, keeps {} and [] apart at every depth.
     *
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array<int, array<string, mixed>>
     */
    protected function echoableContent(array $blocks, string $body): array
    {
        $decoded = json_decode($body);

        foreach ($blocks as $index => $block) {
            if (($block['type'] ?? null) === 'tool_use') {
                $blocks[$index]['input'] = data_get($decoded, "content.{$index}.input") ?? new \stdClass;
            }
        }

        return $blocks;
    }

    protected function chatOpenAiCompatible(string $url, string $system, array $messages, array $tools): array
    {
        $openAiMessages = [['role' => 'system', 'content' => $system]];

        foreach ($messages as $message) {
            if ($message['role'] === 'user' && is_array($message['content'])) {
                $message['content'] = array_map(fn (array $block): array => ($block['type'] ?? '') === 'image'
                    ? ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$block['source']['media_type'].';base64,'.$block['source']['data']]]
                    : $block, $message['content']);
            }
            // Tool-call rounds are already in OpenAI shape — pass through.
            $openAiMessages[] = ($message['role'] === 'tool' || isset($message['tool_calls']))
                ? $message
                : ['role' => $message['role'], 'content' => $message['content']];
        }

        $response = Http::withToken($this->apiKey)
            ->timeout($this->timeoutSeconds)
            ->connectTimeout(min(10, $this->timeoutSeconds))
            ->post($url, array_filter([
                'model' => $this->model,
                $this->outputLimitField($url) => $this->outputLimit(),
                // gpt-6-luna takes tools on Chat Completions only with reasoning switched off (its own docs).
                'reasoning_effort' => $tools !== [] && preg_match('#(?:^|/)gpt-6-luna#i', $this->model) === 1 ? 'none' : null,
                'messages' => $openAiMessages,
                // A plain-text call sends no `tools` key: OpenAI itself and many free models refuse an empty list.
                'tools' => $tools === [] ? null : array_map(fn (array $tool): array => [
                    'type' => 'function',
                    'function' => [
                        'name' => $tool['name'],
                        'description' => $tool['description'],
                        'parameters' => $tool['input_schema'],
                    ],
                ], $tools),
            ], fn (mixed $value): bool => $value !== null))->throw()->json();

        $choice = $response['choices'][0]['message'] ?? [];

        return [
            'text' => $choice['content'] ?? null,
            'tool_calls' => array_map(fn (array $call): array => [
                'id' => $call['id'] ?? uniqid('tool_'),
                'name' => data_get($call, 'function.name', ''),
                'input' => (array) json_decode(data_get($call, 'function.arguments', '{}'), true),
            ], $choice['tool_calls'] ?? []),
            'usage' => (array) ($response['usage'] ?? []),
            'raw_content' => $choice,
            'problem' => match (true) {
                filled($choice['refusal'] ?? null), ($response['choices'][0]['finish_reason'] ?? null) === 'content_filter' => self::REFUSED,
                ($response['choices'][0]['finish_reason'] ?? null) === 'length' => self::CUT_OFF,
                default => null,
            },
        ];
    }

    protected function outputLimit(): int
    {
        return $this->maxTokens + ($this->thinksFirst() ? self::THINKING_ALLOWANCE : 0);
    }

    /** Claude 5 and later and OpenAI's reasoning models think unless they are told not to. */
    protected function thinksFirst(): bool
    {
        return preg_match('/claude-(?:opus|sonnet|haiku|fable|mythos)-(?:[5-9]|\d{2,})(?!\d)/i', $this->model) === 1
            || $this->isOpenAiReasoningModel();
    }

    /** o1, o3, o4-mini, gpt-5 and later, also behind a router prefix such as "openai/o3". */
    protected function isOpenAiReasoningModel(): bool
    {
        return preg_match('#(?:^|/)(?:o\d|gpt-(?:[5-9]|\d{2,})(?!\d))#i', $this->model) === 1;
    }

    /**
     * OpenAI replaced `max_tokens` with `max_completion_tokens` and its reasoning models refuse the old one.
     * Other OpenAI-compatible services mostly still know only `max_tokens`.
     */
    protected function outputLimitField(string $url): string
    {
        return parse_url($url, PHP_URL_HOST) === 'api.openai.com' || $this->isOpenAiReasoningModel()
            ? 'max_completion_tokens'
            : 'max_tokens';
    }
}
