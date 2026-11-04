<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time a person pressed "Suggest reply" in the Email inbox (or was stopped by a limit): the log the owner reads in
 * CRM → Emails → Email inbox settings. Company-owned. The customer's text is not copied here (it is in the conversation);
 * the AI's answer is.
 */
class EmailAiRun extends Model
{
    use BelongsToCompany;

    public const OK = 'ok';

    public const EMPTY = 'empty';

    public const FAILED = 'failed';

    public const BLOCKED_PERSON = 'blocked_person';

    public const BLOCKED_DAY = 'blocked_day';

    protected $fillable = [
        'company_id', 'mailbox_id', 'thread_id', 'user_id', 'status', 'error', 'subject', 'model', 'prompt_chars',
        'input_tokens', 'output_tokens', 'answer',
    ];

    protected function casts(): array
    {
        return ['prompt_chars' => 'integer', 'input_tokens' => 'integer', 'output_tokens' => 'integer'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(EmailMailbox::class, 'mailbox_id');
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(EmailThread::class, 'thread_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::OK => __('Draft given'),
            self::EMPTY => __('No answer'),
            self::FAILED => __('AI service failed'),
            self::BLOCKED_PERSON => __('Stopped: hourly limit'),
            self::BLOCKED_DAY => __('Stopped: daily limit'),
            default => $status,
        };
    }
}
