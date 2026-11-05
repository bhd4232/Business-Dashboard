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

    /** What `kind` says: a person pressed Suggest reply, or the AI answered a received message by itself. */
    public const KIND_SUGGEST = 'suggest';

    public const KIND_AUTO = 'auto';

    /** Automatic runs: the AI sent the reply, wrote it in practice mode only, gave the mail to staff, or left it alone. */
    public const SENT = 'sent';

    public const PRACTICE = 'practice';

    public const HANDED_OVER = 'handed_over';

    public const SKIPPED = 'skipped';

    /** An automatic run that has started and not finished (or died before it could say how it ended). */
    public const WORKING = 'working';

    protected $fillable = [
        'company_id', 'mailbox_id', 'thread_id', 'message_id', 'user_id', 'kind', 'status', 'error', 'subject', 'contact', 'model', 'prompt_chars',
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

    public function isAuto(): bool
    {
        return $this->kind === self::KIND_AUTO;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::OK => __('Draft given'),
            self::EMPTY => __('No answer'),
            self::FAILED => __('AI service failed'),
            self::BLOCKED_PERSON => __('Stopped: hourly limit'),
            self::BLOCKED_DAY => __('Stopped: daily limit'),
            self::SENT => __('Sent by AI'),
            self::PRACTICE => __('Practice (not sent)'),
            self::HANDED_OVER => __('Given to staff'),
            self::SKIPPED => __('Left alone'),
            self::WORKING => __('Working'),
            default => $status,
        };
    }
}
