<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Reached out" tracking of a lead (Noor Solar move: the website staff app asked "did you talk to them?" after every
 * call or message).
 *
 *  - reached: the lead moves from "new" to "contacted" (so a website request leaves Needs attention through the
 *    ordinary status hook), the last contact is stamped, and the count of tries that got no answer starts again;
 *  - no answer: that count goes up by one and nothing else changes;
 *  - either way a follow-up date can be set (which makes the follow-up reminder fire again), and a line goes into the
 *    lead's history so the next person sees what was tried.
 */
class LeadContactService
{
    public const OUTCOME_REACHED = 'reached';

    public const OUTCOME_NO_ANSWER = 'no_answer';

    public const OUTCOMES = [
        self::OUTCOME_REACHED => 'Reached',
        self::OUTCOME_NO_ANSWER => 'No answer',
    ];

    /** Channel => the history type it is written as. */
    public const CHANNELS = [
        'call' => 'call',
        'whatsapp' => 'message',
        'email' => 'message',
        'visit' => 'meeting',
    ];

    public const CHANNEL_LABELS = [
        'call' => 'Call',
        'whatsapp' => 'WhatsApp',
        'email' => 'Email',
        'visit' => 'Visit',
    ];

    public function record(
        Lead $lead,
        string $outcome,
        string $channel = 'call',
        ?string $note = null,
        ?CarbonInterface $followUpAt = null,
        ?User $by = null,
    ): Lead {
        if (! array_key_exists($outcome, self::OUTCOMES)) {
            throw ValidationException::withMessages(['outcome' => __('Choose whether the person was reached.')]);
        }

        $channel = array_key_exists($channel, self::CHANNELS) ? $channel : 'call';
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null;

        return DB::transaction(function () use ($lead, $outcome, $channel, $note, $followUpAt, $by): Lead {
            $lead = Lead::query()->lockForUpdate()->findOrFail($lead->getKey());

            if ($outcome === self::OUTCOME_REACHED) {
                if ($lead->status === 'new') {
                    $lead->status = 'contacted';
                }

                $lead->last_contacted_at = now();
                $lead->last_contacted_by = $by?->name;
                $lead->contact_attempts = 0;
            } else {
                $lead->contact_attempts = (int) $lead->contact_attempts + 1;
            }

            if ($followUpAt !== null) {
                $lead->next_follow_up_at = $followUpAt;
            }

            $lead->save();

            $activity = new LeadActivity([
                'lead_id' => $lead->getKey(),
                'user_id' => $by?->getKey(),
                'type' => self::CHANNELS[$channel],
                'note' => $this->line($outcome, $channel, $note, $followUpAt),
                'next_action_at' => $followUpAt,
            ]);
            $activity->save();

            return $lead;
        });
    }

    /** The history line, in plain English like the other lines the CRM writes itself. */
    protected function line(string $outcome, string $channel, ?string $note, ?CarbonInterface $followUpAt): string
    {
        $text = self::OUTCOMES[$outcome].' ('.strtolower(self::CHANNEL_LABELS[$channel]).')';

        if ($note !== null) {
            $text .= ': '.$note;
        }

        if ($followUpAt !== null) {
            $text .= ' — follow-up set for '.$followUpAt->format('Y-m-d H:i');
        }

        return $text;
    }
}
