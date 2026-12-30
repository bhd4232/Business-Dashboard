<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\BanglaDigits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One switch of a chat between the AI and the team (append-only). */
class ConversationModeEvent extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    /** Notes the app writes when it hands a chat to the team; each has its translation. */
    private const SYSTEM_NOTES = [
        'AI processing failed; please review this conversation.',
        'AI could not produce a verified reply; staff review is required.',
        'AI did not produce a structured reply.',
        'The AI answer was cut off; staff review is required.',
        'The AI declined to answer; staff review is required.',
        'AI time or token budget reached.',
        'AI could not reach an answer within the tool budget.',
        'Daily AI run limit reached.',
        'Too many consecutive AI replies — a human should take over.',
        'Customer message needs a human (complaint/negotiation/human request).',
        'Customer asked about a refund or return and no saved answer covers it.',
        'Customer says they have paid; a person must check the payment.',
        'Customer sent what looks like a payment screenshot; a person must check the payment.',
        'Customer asked for a phone call.',
        'Customer asked for a booking.',
        'Sales follow-up is ready for staff review.',
        'Sales follow-up delivery needs manual reconciliation.',
    ];

    public const SOURCES = [
        'dashboard' => 'Dashboard',
        'ai' => 'AI',
        'auto_revert' => 'Auto-revert',
        'staff_reply' => 'Answered',
        'page_reply' => 'Page inbox',
        'phone_reply' => 'Answered from the phone',
        'dot_command' => 'Dot command',
        'bulk' => 'Bulk',
    ];

    protected $guarded = ['id'];

    protected $casts = ['revert_at' => 'datetime', 'created_at' => 'datetime'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The note on a switch, said in the screen's language when the app wrote it itself. The AI's own words and a
     * note a person typed stay as they were written.
     */
    public static function noteForScreen(?string $note): ?string
    {
        $note = trim((string) $note);

        if (preg_match('/^AI confidence (\d+(?:\.\d+)?) below threshold\.$/', $note, $match) === 1) {
            return __('The AI was only :percent% sure of its answer.', ['percent' => BanglaDigits::number((int) round((float) $match[1] * 100))]);
        }

        return match (true) {
            $note === '' => null,
            in_array($note, ['AI flagged the question for a human.', 'AI requested a human.'], true) => __('The AI asked for a person to answer this.'),
            in_array($note, self::SYSTEM_NOTES, true) => __($note),
            default => $note,
        };
    }
}
