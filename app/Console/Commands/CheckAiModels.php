<?php

namespace App\Console\Commands;

use App\Filament\Pages\Integrations;
use App\Models\Company;
use App\Services\Ai\AiModelCheck;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CheckAiModels extends Command
{
    protected $signature = 'ai:check-models';

    protected $description = 'Warn Super Admins when a saved AI model is switched off, or its key no longer works';

    /** The same list of problems is told again only after this many days. */
    public const REMIND_AFTER_DAYS = 7;

    public function handle(AiModelCheck $check, BusinessNotificationService $notifications, CompanyContext $context): int
    {
        foreach (Company::query()->where('is_active', true)->get() as $company) {
            try {
                $problems = $context->within($company, fn (): array => $check->problems($company));
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            if ($problems === []) {
                continue;
            }

            $this->warn($company->name.': '.implode(' | ', $problems));

            $key = 'ai-model-check:'.$company->getKey().':'.sha1(implode('|', $problems));

            if (! Cache::add($key, true, now()->addDays(self::REMIND_AFTER_DAYS))) {
                continue;
            }

            $shown = array_slice($problems, 0, 3);
            $body = $company->name.' — '.implode(' · ', $shown);

            if (count($problems) > count($shown)) {
                $body .= ' '.__('(and :count more)', ['count' => count($problems) - count($shown)]);
            }

            $notifications->notifySuperAdmins(
                'ai-model-check',
                __('An AI setting needs attention'),
                $body,
                ['company_id' => (string) $company->getKey()],
                Integrations::getUrl(['service' => 'ai'], panel: 'admin'),
                __('Open AI settings'),
            );
        }

        return self::SUCCESS;
    }
}
