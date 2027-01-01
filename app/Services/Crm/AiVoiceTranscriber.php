<?php

namespace App\Services\Crm;

use App\Models\ConversationMessage;
use App\Services\Ai\AiUsage;
use App\Services\CompanyStorageService;
use App\Support\SecretScrubber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Transcribes an incoming voice note to plain text via an OpenAI-compatible
 * `/audio/transcriptions` endpoint — the one wire shape OpenAI, Groq, and most
 * self-hosted Whisper servers all speak, the
 * same "one format covers nearly every provider" approach AiLlmClient takes
 * for chat. The transcript is written into the message's own `body`
 * (AiReplyService does this) so it flows through the normal text-based reply
 * pipeline — and shows up in the Inbox thread for staff — unchanged.
 *
 * Always mocked with Http::fake() in tests — never called live there.
 */
class AiVoiceTranscriber
{
    public const DEFAULT_URL = 'https://api.openai.com/v1/audio/transcriptions';

    /** OpenAI's model; a blank setting means this on OpenAI's own endpoint. */
    public const OPENAI_MODEL = 'gpt-transcribe';

    /** What OpenAI-compatible servers usually serve, for a blank model on a custom endpoint. */
    public const COMPATIBLE_MODEL = 'whisper-1';

    /** The endpoint's upload cap. */
    protected const MAX_BYTES = 25 * 1024 * 1024;

    public function transcribe(ConversationMessage $message, array $settings): ?string
    {
        if (blank($settings['voice_api_key'] ?? null) || blank($message->media_path)) {
            return null;
        }

        $company = $message->conversation->company;
        $storage = app(CompanyStorageService::class);
        $location = $storage->locatePrivate($message->media_path, $company);

        if (! $location || Storage::disk($location['disk'])->size($location['path']) > self::MAX_BYTES) {
            return null;
        }

        $bytes = $storage->readPrivate($message->media_path, $company);

        if (! $bytes) {
            return null;
        }

        $url = $settings['voice_base_url'] ?: self::DEFAULT_URL;
        $model = $settings['voice_model'] ?: self::defaultModel($url);
        $usage = app(AiUsage::class);

        if (! $usage->allowed((int) $company->getKey(), AiUsage::VOICE, $model)) {
            return null;
        }

        // Transcription is priced by the minute, not at the chat model's token prices: no cost is guessed.
        $row = ['provider' => (string) parse_url($url, PHP_URL_HOST), 'model' => $model, 'cost_usd' => null];
        $started = microtime(true);

        try {
            $response = Http::withToken($settings['voice_api_key'])
                ->timeout(60)
                ->connectTimeout(10)
                ->attach('file', $bytes, 'voice-note.'.$this->extension($message->media_mime))
                ->post($url, self::formFields($model))
                ->throw()
                ->json();
        } catch (\Throwable $exception) {
            $error = SecretScrubber::scrub($exception->getMessage(), [$settings['voice_api_key']]);
            Log::warning('CRM voice transcription failed.', ['message_id' => $message->getKey(), 'error' => $error]);
            report(new RuntimeException("CRM voice transcription failed: {$error}"));
            $usage->record((int) $company->getKey(), AiUsage::VOICE, [...$row, 'status' => AiUsage::FAILED, 'error' => $error, 'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);

            return null;
        }

        $usage->record((int) $company->getKey(), AiUsage::VOICE, [
            ...$row,
            ...AiUsage::tokens((array) ($response['usage'] ?? [])),
            'status' => AiUsage::OK,
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        $text = trim((string) ($response['text'] ?? ''));

        return $text !== '' ? mb_substr($text, 0, 4000) : null;
    }

    public static function defaultModel(string $url): string
    {
        return parse_url($url, PHP_URL_HOST) === 'api.openai.com' ? self::OPENAI_MODEL : self::COMPATIBLE_MODEL;
    }

    /**
     * The form fields sent with the audio. They name the expected language, so
     * the model does not have to guess it from a short voice note.
     * gpt-transcribe reads a list (`languages[]`), which lets mixed Bangla and
     * English be named; other models read a single `language`. Each part is
     * spelled out because an array value would be sent as `languages[0]`.
     *
     * @return list<array{name: string, contents: string}>
     */
    public static function formFields(string $model): array
    {
        $languages = str_starts_with($model, self::OPENAI_MODEL)
            ? ['languages[]' => ['bn', 'en']]
            : ['language' => ['bn']];

        $fields = [['name' => 'model', 'contents' => $model]];

        foreach ($languages as $name => $codes) {
            foreach ($codes as $code) {
                $fields[] = ['name' => $name, 'contents' => $code];
            }
        }

        return $fields;
    }

    protected function extension(?string $mime): string
    {
        return match (true) {
            str_contains((string) $mime, 'ogg') => 'ogg',
            str_contains((string) $mime, 'mpeg'), str_contains((string) $mime, 'mp3') => 'mp3',
            str_contains((string) $mime, 'wav') => 'wav',
            str_contains((string) $mime, 'webm') => 'webm',
            default => 'm4a',
        };
    }
}
