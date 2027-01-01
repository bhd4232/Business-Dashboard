<?php

namespace App\Services\Ai;

use App\Services\Crm\AiLlmClient;
use App\Services\Crm\AiVoiceTranscriber;
use App\Support\AiModelCatalog;
use App\Support\SecretScrubber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Says whether a saved AI connection works: the address, the key and the model name. A text or voice connection is
 * asked for a tiny answer, which costs a fraction of a paisa. An image or video provider is only asked about its
 * model, which makes nothing and costs nothing.
 *
 * Every answer is ['status' => OK|FAILED|UNTESTED, 'message' => a sentence for the person who asked].
 */
class AiConnectionCheck
{
    public const OK = 'ok';

    public const FAILED = 'failed';

    /** Nothing is known to be wrong, but it could not be checked (a custom address, or a provider that is busy). */
    public const UNTESTED = 'untested';

    /** @var array<string, string> a provider's own address, which may be asked about a model for free */
    private const OFFICIAL_HOSTS = [
        'api.anthropic.com' => 'anthropic',
        'api.openai.com' => 'openai',
        'generativelanguage.googleapis.com' => 'google',
        'openrouter.ai' => 'openrouter',
    ];

    /** The provider behind an address, when it is that provider's own; null for a proxy or a server of one's own. */
    public static function officialProvider(string $url): ?string
    {
        return self::OFFICIAL_HOSTS[(string) parse_url($url, PHP_URL_HOST)] ?? null;
    }

    /** @return array{status: string, message: string} */
    public function text(string $apiFormat, string $apiKey, string $model, ?string $baseUrl): array
    {
        if ($apiKey === '' || $model === '') {
            return $this->result(self::FAILED, __('Enter the model name and the API key first.'));
        }

        try {
            $reply = (new AiLlmClient($apiFormat === 'openai' ? 'openai' : 'anthropic', $apiKey, $model, $baseUrl ?: null, 30, 32))
                ->chat('This is a connection test. Answer with the single word OK.', [['role' => 'user', 'content' => 'Say OK.']], []);
        } catch (Throwable $exception) {
            return $this->failure($exception, $apiKey, $model);
        }

        if ($reply['problem'] === null && blank($reply['text']) && $reply['tool_calls'] === []) {
            return $this->result(self::FAILED, __('The address answered, but not like an AI service. Check the address and the API format.'));
        }

        return $this->works($model);
    }

    /** @return array{status: string, message: string} */
    public function voice(string $apiKey, string $model, ?string $url): array
    {
        if ($apiKey === '') {
            return $this->result(self::FAILED, __('Enter the API key first.'));
        }

        $url = $url ?: AiVoiceTranscriber::DEFAULT_URL;
        $model = $model !== '' ? $model : AiVoiceTranscriber::defaultModel($url);

        try {
            $response = Http::withToken($apiKey)
                ->timeout(60)
                ->connectTimeout(10)
                ->attach('file', $this->silence(), 'connection-test.wav')
                ->post($url, AiVoiceTranscriber::formFields($model))
                ->throw()
                ->json();
        } catch (Throwable $exception) {
            return $this->failure($exception, $apiKey, $model);
        }

        if (! is_array($response) || ! array_key_exists('text', $response)) {
            return $this->result(self::FAILED, __('The address answered, but not like a transcription service. Check the address.'));
        }

        return $this->works($model);
    }

    /**
     * An image or video provider profile. Only the key and the model are asked about.
     *
     * @param  array<string, mixed>  $profile
     * @return array{status: string, message: string}
     */
    public function media(array $profile): array
    {
        $format = (string) ($profile['api_format'] ?? '');
        $apiKey = (string) ($profile['api_key'] ?? '');
        $model = trim((string) ($profile['model'] ?? ''));
        $baseUrl = trim((string) ($profile['base_url'] ?? ''));

        $provider = self::mediaProvider($format, $baseUrl);

        if ($provider === null) {
            return $this->result(self::UNTESTED, __('A custom address can only be tested by making something with it.'));
        }

        if ($apiKey === '' || $model === '') {
            return $this->result(self::FAILED, __('Enter the model name and the API key first.'));
        }

        if (AiModelCatalog::isRetired($model)) {
            return $this->result(self::FAILED, (string) AiModelCatalog::message($model));
        }

        return $this->model($provider, $apiKey, $model);
    }

    /** The provider of an image or video profile that may be asked about its model for free. */
    public static function mediaProvider(string $format, string $baseUrl): ?string
    {
        if (! in_array($format, ['openai', 'google', 'openrouter'], true)) {
            return null;
        }

        return $baseUrl === '' || self::officialProvider($baseUrl) === $format ? $format : null;
    }

    /**
     * Asks a provider's own address about one model. Makes nothing and costs nothing. OpenRouter is only asked
     * about the key: it has no free question about one model.
     *
     * @return array{status: string, message: string}
     */
    public function model(string $provider, string $apiKey, string $model): array
    {
        $name = rawurlencode((string) preg_replace('#^models/#', '', $model));

        try {
            $response = match ($provider) {
                'anthropic' => $this->request()->withHeaders(['x-api-key' => $apiKey, 'anthropic-version' => '2023-06-01'])
                    ->get("https://api.anthropic.com/v1/models/{$name}"),
                'openai' => $this->request()->withToken($apiKey)->get("https://api.openai.com/v1/models/{$name}"),
                'google' => $this->request()->withHeaders(['x-goog-api-key' => $apiKey])
                    ->get("https://generativelanguage.googleapis.com/v1beta/models/{$name}"),
                'openrouter' => $this->request()->withToken($apiKey)->get('https://openrouter.ai/api/v1/key'),
                default => null,
            };
        } catch (ConnectionException) {
            return $this->result(self::UNTESTED, __('The provider could not be reached. Try again later.'));
        }

        if ($response === null) {
            return $this->result(self::UNTESTED, __('A custom address can only be tested by making something with it.'));
        }

        if ($response->successful()) {
            return $provider === 'openrouter'
                ? $this->result(self::OK, __('The key works. OpenRouter cannot check the model name without using it.'))
                : $this->result(self::OK, __('The key works and the model ":model" is there.', ['model' => $model]));
        }

        $status = $response->status();

        return match (true) {
            // Google answers 400 to a key it does not know.
            $status === 401, $status === 403, $status === 400 && $provider === 'google' => $this->result(self::FAILED, __('The provider refused the API key (HTTP :status).', ['status' => $status])),
            $status === 404 => $this->result(self::FAILED, __('The provider has no model called ":model".', ['model' => $model])),
            default => $this->result(self::UNTESTED, __('The provider could not be checked (HTTP :status). Try again later.', ['status' => $status])),
        };
    }

    private function request(): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(10)->acceptJson();
    }

    /** @return array{status: string, message: string} */
    private function works(string $model): array
    {
        return $this->result(self::OK, __('It works: the key and the model ":model" answered.', ['model' => $model]));
    }

    /** @return array{status: string, message: string} */
    private function failure(Throwable $exception, string $apiKey, string $model): array
    {
        if ($exception instanceof ConnectionException) {
            return $this->result(self::FAILED, __('The address could not be reached. Check it and try again.'));
        }

        if ($exception instanceof RequestException) {
            $status = $exception->response->status();
            $said = data_get($exception->response->json(), 'error.message') ?? data_get($exception->response->json(), 'error');
            $said = is_string($said) && $said !== '' ? $said : $exception->response->body();

            return $this->result(self::FAILED, __('The provider refused the test (HTTP :status): :error', [
                'status' => $status,
                'error' => Str::limit(SecretScrubber::scrub($said, [$apiKey]), 200),
            ]));
        }

        return $this->result(self::FAILED, Str::limit(SecretScrubber::scrub($exception->getMessage(), [$apiKey]), 300));
    }

    /** Half a second of silence, as a WAV file. */
    private function silence(): string
    {
        $samples = str_repeat("\0\0", 8000);

        return 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16)
            .'data'.pack('V', strlen($samples)).$samples;
    }

    /** @return array{status: string, message: string} */
    private function result(string $status, string $message): array
    {
        return ['status' => $status, 'message' => $message];
    }
}
