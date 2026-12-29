<?php

namespace App\Services\Ai;

use App\Models\Company;
use App\Services\Crm\AiLlmClient;
use App\Services\Crm\AiSettingsService;
use App\Services\Crm\AiVoiceTranscriber;
use App\Services\ExpenseScan\ExpenseScanConfigService;
use App\Services\ImageGeneration\ImageProviderSettingsService;
use App\Services\PromptEnhancement\PromptEnhancerConfigService;
use App\Services\Translation\TranslationEngine;
use App\Services\Translation\TranslationSettings;
use App\Services\VideoGeneration\VideoProviderSettingsService;
use App\Support\AiModelCatalog;

/**
 * Looks at every AI model a company has set up and says which of them will not work: switched off (or about to be)
 * by its provider, not there, or refused because of the key. Only free questions are asked, and only at a
 * provider's own address; a proxy or a server of one's own is left alone.
 */
class AiModelCheck
{
    /** @var array<string, array{status: string, message: string}> one question per provider, key and model */
    private array $answers = [];

    public function __construct(protected AiConnectionCheck $connections) {}

    /** @return list<string> one sentence per problem, "Where: what" */
    public function problems(Company $company): array
    {
        $problems = [];

        foreach ($this->connectionsOf($company) as $connection) {
            $problem = $this->problem($connection);

            if ($problem !== null) {
                $problems[] = $connection['where'].': '.$problem;
            }
        }

        return $problems;
    }

    /**
     * The company's AI connections that are switched on and have a key.
     *
     * @return list<array{where: string, provider: ?string, model: string, api_key: string}>
     */
    public function connectionsOf(Company $company): array
    {
        return [
            ...$this->textTools($company),
            ...$this->helpers($company),
            ...$this->mediaProfiles($company),
        ];
    }

    /** @param  array{where: string, provider: ?string, model: string, api_key: string}  $connection */
    private function problem(array $connection): ?string
    {
        if ($connection['provider'] === null) {
            return null;
        }

        $notice = AiModelCatalog::notice($connection['model']);

        if ($notice['retired'] ?? false) {
            return AiModelCatalog::message($connection['model']);
        }

        $cacheKey = $connection['provider'].'|'.$connection['model'].'|'.$connection['api_key'];
        $answer = $this->answers[$cacheKey] ??= $this->connections->model($connection['provider'], $connection['api_key'], $connection['model']);

        if ($answer['status'] === AiConnectionCheck::FAILED) {
            return $answer['message'];
        }

        // Still works, but the provider has given it a last day.
        return $notice === null ? null : AiModelCatalog::message($connection['model']);
    }

    /** @return list<array{where: string, provider: ?string, model: string, api_key: string}> */
    private function textTools(Company $company): array
    {
        $names = [
            AiSettingsService::TOOL_MESSAGING => __('Auto Messaging'),
            AiSettingsService::TOOL_AD_ASSISTANT => __('Ad Assistant'),
            AiSettingsService::TOOL_LANDING_PAGE => __('Landing Page Builder'),
            AiSettingsService::TOOL_ORDER_AUTOFILL => __('Order Form AI Fill'),
            AiSettingsService::TOOL_CONTENT => __('Content Creation'),
        ];
        $connections = [];

        foreach ($names as $tool => $name) {
            $settings = app(AiSettingsService::class)->all($company, $tool);

            if (! $settings['enabled']) {
                continue;
            }

            if (filled($settings['api_key'])) {
                $connections[] = $this->text($name, $settings['api_format'], $settings['base_url'], $settings['model'], $settings['api_key']);
            }

            if ($tool !== AiSettingsService::TOOL_MESSAGING) {
                continue;
            }

            if ($settings['vision_enabled'] && $settings['image_model_enabled'] && filled($settings['image_api_key'])) {
                $connections[] = $this->text(__('Customer photo reading'), $settings['image_api_format'], $settings['image_base_url'], $settings['image_model'], $settings['image_api_key']);
            }

            if ($settings['voice_enabled'] && filled($settings['voice_api_key'])) {
                $url = $settings['voice_base_url'] ?: AiVoiceTranscriber::DEFAULT_URL;
                $connections[] = [
                    'where' => __('Voice notes'),
                    'provider' => AiConnectionCheck::officialProvider($url),
                    'model' => $settings['voice_model'] ?: AiVoiceTranscriber::defaultModel($url),
                    'api_key' => $settings['voice_api_key'],
                ];
            }
        }

        return $connections;
    }

    /** The prompt enhancer, the expense scan and the translation engine. @return list<array<string, mixed>> */
    private function helpers(Company $company): array
    {
        $connections = [];

        foreach ([
            __('Prompt Enhancer') => app(PromptEnhancerConfigService::class),
            __('Expense scan') => app(ExpenseScanConfigService::class),
        ] as $name => $service) {
            if ($service->isConfigured($company)) {
                $config = $service->all($company);
                $connections[] = $this->text($name, $config['api_format'], $config['base_url'], $config['model'], $config['api_key']);
            }
        }

        $translation = TranslationSettings::forCompany((int) $company->getKey());

        if ($translation->engine->usesModel() && $translation->apiKey !== null && $translation->model !== null) {
            $connections[] = $this->text(
                __('Translation'),
                $translation->engine === TranslationEngine::Anthropic ? 'anthropic' : 'openai',
                $translation->engine->usesBaseUrl() ? $translation->baseUrl : null,
                $translation->model,
                $translation->apiKey,
            );
        }

        return $connections;
    }

    /** @return list<array<string, mixed>> */
    private function mediaProfiles(Company $company): array
    {
        $connections = [];

        foreach ([
            [app(ImageProviderSettingsService::class), 'Image provider ":name"'],
            [app(VideoProviderSettingsService::class), 'Video provider ":name"'],
        ] as [$service, $where]) {
            foreach ($service->all($company) as $profile) {
                if (! $service->isConfigured($profile) || blank($profile['api_key'])) {
                    continue;
                }

                $connections[] = [
                    'where' => __($where, ['name' => $profile['label']]),
                    'provider' => AiConnectionCheck::mediaProvider($profile['api_format'], (string) ($profile['base_url'] ?? '')),
                    'model' => (string) $profile['model'],
                    'api_key' => (string) $profile['api_key'],
                ];
            }
        }

        return $connections;
    }

    /** @return array{where: string, provider: ?string, model: string, api_key: string} */
    private function text(string $where, string $apiFormat, ?string $baseUrl, string $model, string $apiKey): array
    {
        $url = $baseUrl ?: ($apiFormat === 'openai' ? AiLlmClient::DEFAULT_OPENAI_URL : AiLlmClient::DEFAULT_ANTHROPIC_URL);

        return [
            'where' => $where,
            'provider' => AiConnectionCheck::officialProvider($url),
            'model' => $model,
            'api_key' => $apiKey,
        ];
    }
}
