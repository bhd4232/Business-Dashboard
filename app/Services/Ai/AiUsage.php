<?php

namespace App\Services\Ai;

use App\Models\AiUsageLog;
use App\Support\SecretScrubber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Throwable;

/**
 * The one log of every call the ERP makes to an AI service, and the door a call goes through: a company that set a
 * monthly budget and asked to be stopped there gets no further calls that month. Writing the log never breaks the
 * work that made the call.
 */
class AiUsage
{
    public const MESSAGING = 'messaging';

    public const SUPPORT_CHAT = 'support_chat';

    public const EMAIL_SUGGEST = 'email_suggest';

    public const EMAIL_AUTO = 'email_auto';

    public const VISION = 'vision';

    public const VOICE = 'voice';

    public const AD_ASSISTANT = 'ad_assistant';

    public const LANDING_PAGE = 'landing_page';

    public const ORDER_AUTOFILL = 'order_autofill';

    public const EXPENSE_SCAN = 'expense_scan';

    public const BANK_CHECK = 'bank_check';

    public const PROMPT_ENHANCER = 'prompt_enhancer';

    public const TRANSLATION = 'translation';

    public const IMAGE = 'image';

    public const VIDEO = 'video';

    public const CONTENT = 'content';

    /** @var array<string, string> what each feature is called on the screen */
    public const FEATURES = [
        self::MESSAGING => 'Auto Messaging',
        self::SUPPORT_CHAT => 'Support chat',
        self::EMAIL_SUGGEST => 'Email reply suggestion',
        self::EMAIL_AUTO => 'Email auto reply',
        self::VISION => 'Customer photo reading',
        self::VOICE => 'Voice notes',
        self::AD_ASSISTANT => 'Ad Assistant',
        self::LANDING_PAGE => 'Landing Page Builder',
        self::ORDER_AUTOFILL => 'Order Form AI Fill',
        self::EXPENSE_SCAN => 'Expense scan',
        self::BANK_CHECK => 'Bank copy check',
        self::PROMPT_ENHANCER => 'Prompt Enhancer',
        self::TRANSLATION => 'Translation',
        self::IMAGE => 'AI images',
        self::VIDEO => 'AI videos',
        self::CONTENT => 'Content Creation',
    ];

    public const OK = 'ok';

    public const CUT_OFF = 'cut_off';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    public const BLOCKED = 'blocked';

    /** @var array<string, string> */
    public const STATUSES = [
        self::OK => 'Worked',
        self::CUT_OFF => 'Cut off',
        self::REFUSED => 'Refused',
        self::FAILED => 'Failed',
        self::BLOCKED => 'Stopped by budget',
    ];

    public function __construct(protected AiBudget $budget) {}

    /** False when the month's budget is used up and blocking is on; the stopped call is logged. */
    public function allowed(?int $companyId, string $feature, ?string $model, ?int $userId = null): bool
    {
        if ($companyId === null || ! $this->budget->blocks($companyId)) {
            return true;
        }

        $this->record($companyId, $feature, [
            'model' => $model,
            'status' => self::BLOCKED,
            'error' => $this->blockedMessage(),
            ...($userId === null ? [] : ['user_id' => $userId]),
        ]);

        return false;
    }

    /** @throws AiBudgetExceeded */
    public function ensureAllowed(?int $companyId, string $feature, ?string $model, ?int $userId = null): void
    {
        if (! $this->allowed($companyId, $feature, $model, $userId)) {
            throw new AiBudgetExceeded($this->blockedMessage());
        }
    }

    /**
     * Writes one row. Without a cost_usd, a price is worked out from the token counts when prices are set.
     *
     * @param  array<string, mixed>  $fields  AiUsageLog columns
     */
    public function record(?int $companyId, string $feature, array $fields): void
    {
        if ($companyId === null) {
            return;
        }

        try {
            if (! array_key_exists('cost_usd', $fields) && (isset($fields['input_tokens']) || isset($fields['output_tokens']))) {
                $fields['cost_usd'] = $this->budget->textCost($companyId, $feature, (int) ($fields['input_tokens'] ?? 0), (int) ($fields['output_tokens'] ?? 0));
            }

            if (filled($fields['error'] ?? null)) {
                $fields['error'] = Str::limit(SecretScrubber::scrub((string) $fields['error']), 490);
            }

            $fields['model'] = filled($fields['model'] ?? null) ? Str::limit((string) $fields['model'], 180, '') : null;

            AiUsageLog::query()->create([
                // A queued job has no session; it says who asked through the context.
                'user_id' => Auth::guard('web')->id() ?? Context::get('ai_user_id'),
                ...$fields,
                'company_id' => $companyId,
                'feature' => $feature,
            ]);

            if ((float) ($fields['cost_usd'] ?? 0) > 0) {
                $this->budget->warnIfSpent($companyId);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Input and output tokens from either wire format; cached input tokens are part of the input.
     *
     * @param  array<string, mixed>  $usage
     * @return array{input_tokens: ?int, output_tokens: ?int}
     */
    public static function tokens(array $usage): array
    {
        $input = $usage['input_tokens'] ?? $usage['prompt_tokens'] ?? null;
        $output = $usage['output_tokens'] ?? $usage['completion_tokens'] ?? null;

        if ($input !== null) {
            $input = (int) $input + (int) ($usage['cache_creation_input_tokens'] ?? 0) + (int) ($usage['cache_read_input_tokens'] ?? 0);
        }

        return ['input_tokens' => $input, 'output_tokens' => $output === null ? null : (int) $output];
    }

    public function blockedMessage(): string
    {
        return __('This month\'s AI budget is used up. A super admin can raise it under Reports → AI usage.');
    }
}
