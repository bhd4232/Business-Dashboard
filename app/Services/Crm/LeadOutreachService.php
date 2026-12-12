<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * "Did you reach them?" after a call, a WhatsApp, an e-mail or a visit (Noor Solar move, step 1b; the website's
 * `src/lib/outreach.ts`):
 *
 * - Reached: a new lead becomes "contacted" (which also answers its Needs attention item), `last_contacted_at` /
 *   `last_contacted_by` are stamped and the unanswered attempts go back to 0.
 * - No answer: one more unanswered attempt, nothing else changes.
 *
 * Either can set the follow-up date. The attempt is a LeadActivity whose `type` is the channel and `outcome` the
 * answer. The follow-up date is the lead's own `next_follow_up_at`, so the existing reminder
 * (`crm:send-follow-up-reminders`) tells the assigned staff member when it is due; a lead nobody is assigned to is
 * given to the person who set the date, so the reminder reaches someone.
 */
class LeadOutreachService
{
    public function record(
        Lead $lead,
        string $channel,
        string $outcome,
        ?string $note = null,
        ?CarbonInterface $followUpAt = null,
        ?User $actor = null,
    ): Lead {
        if (! in_array($channel, LeadActivity::CHANNELS, true)) {
            throw new InvalidArgumentException("Unknown outreach channel [{$channel}].");
        }

        if (! array_key_exists($outcome, LeadActivity::OUTCOMES)) {
            throw new InvalidArgumentException("Unknown outreach outcome [{$outcome}].");
        }

        $note = filled($note) ? mb_substr(trim($note), 0, 500) : null;

        return DB::transaction(function () use ($lead, $channel, $outcome, $note, $followUpAt, $actor): Lead {
            if ($outcome === LeadActivity::OUTCOME_REACHED) {
                if ($lead->status === 'new') {
                    $lead->status = 'contacted';
                }

                $lead->last_contacted_at = now();
                $lead->last_contacted_by = $actor?->getKey();
                $lead->contact_attempts = 0;
            } else {
                $lead->contact_attempts = (int) $lead->contact_attempts + 1;
            }

            if ($followUpAt !== null) {
                $this->applyFollowUp($lead, $followUpAt, $actor);
            }

            $lead->save();

            LeadActivity::query()->create([
                'lead_id' => $lead->getKey(),
                'user_id' => $actor?->getKey(),
                'type' => $channel,
                'outcome' => $outcome,
                'note' => $note,
                'next_action_at' => $followUpAt,
            ]);

            return $lead;
        });
    }

    /** Sets (a date) or clears (null) the follow-up date, with a line in the lead's timeline. */
    public function setFollowUp(Lead $lead, ?CarbonInterface $followUpAt, ?User $actor = null): Lead
    {
        return DB::transaction(function () use ($lead, $followUpAt, $actor): Lead {
            if ($followUpAt === null) {
                $lead->next_follow_up_at = null;
            } else {
                $this->applyFollowUp($lead, $followUpAt, $actor);
            }

            $lead->save();

            LeadActivity::query()->create([
                'lead_id' => $lead->getKey(),
                'user_id' => $actor?->getKey(),
                'type' => 'follow_up',
                'note' => $followUpAt === null ? 'Follow-up cleared' : null,
                'next_action_at' => $followUpAt,
            ]);

            return $lead;
        });
    }

    /** The new date re-arms the reminder (Lead::booted clears follow_up_reminded_at when the date moves). */
    protected function applyFollowUp(Lead $lead, CarbonInterface $followUpAt, ?User $actor): void
    {
        $lead->next_follow_up_at = $followUpAt;

        if ($lead->assigned_to === null && $actor !== null) {
            $lead->assigned_to = $actor->getKey();
        }
    }
}
